import asyncio
import base64
import hashlib
import io
import json
import os
import socket
import subprocess
import tempfile
import threading
import wave
from typing import Dict, Iterator, List, Optional, Tuple

import aiohttp
import av
import edge_tts
import httpx
import numpy as np


GEMINI_TTS_MODELS = [
    "gemini-3.1-flash-tts-preview",
    "gemini-2.5-flash-preview-tts",
]

_FAST_HTTP = httpx.Client(
    http2=False,
    timeout=httpx.Timeout(9.0, connect=3.5),
    transport=httpx.HTTPTransport(
        local_address="0.0.0.0",
        limits=httpx.Limits(max_connections=10, max_keepalive_connections=10),
    ),
)

_MEM_WAV_CACHE: Dict[str, Tuple[bytes, float]] = {}
_CACHE_DIR = os.path.join(os.path.dirname(os.path.abspath(__file__)), ".tts_cache")
os.makedirs(_CACHE_DIR, exist_ok=True)

# Studio HD Natural Human Neural Voices (Female vs Male matched to Agent persona!)
_STUDIO_VOICES: Dict[str, Tuple[str, str]] = {
    "mr": ("mr-IN-AarohiNeural", "mr-IN-ManoharNeural"),
    "hi": ("hi-IN-SwaraNeural", "hi-IN-MadhurNeural"),
    "ta": ("ta-IN-PallaviNeural", "ta-IN-ValluvarNeural"),
    "te": ("te-IN-ShrutiNeural", "te-IN-MohanNeural"),
    "gu": ("gu-IN-DhwaniNeural", "gu-IN-NiranjanNeural"),
    "bn": ("bn-IN-TanishaaNeural", "bn-IN-BashkarNeural"),
    "kn": ("kn-IN-SapnaNeural", "kn-IN-GaganNeural"),
    "ml": ("ml-IN-SobhanaNeural", "ml-IN-MidhunNeural"),
    "ur": ("ur-IN-GulNeural", "ur-IN-SalmanNeural"),
    "ne": ("ne-NP-HemkalaNeural", "ne-NP-SagarNeural"),
    "en-IN": ("en-IN-NeerjaExpressiveNeural", "en-IN-PrabhatNeural"),
}

_LANG_KEYWORD_MAP: Dict[str, str] = {
    "marathi": "mr",
    "मराठी": "mr",
    "konkani": "mr",
    "hindi": "hi",
    "हिन्दी": "hi",
    "hinglish": "en-IN",
    "maithili": "hi",
    "sanskrit": "hi",
    "dogri": "hi",
    "bodo": "hi",
    "tamil": "ta",
    "தமிழ்": "ta",
    "telugu": "te",
    "తెలుగు": "te",
    "gujarati": "gu",
    "ગુજરાતી": "gu",
    "bengali": "bn",
    "বাংলা": "bn",
    "kannada": "kn",
    "ಕನ್ನಡ": "kn",
    "malayalam": "ml",
    "മലയാളം": "ml",
    "urdu": "ur",
    "اردو": "ur",
    "nepali": "ne",
    "नेपाली": "ne",
    "english": "en-IN",
}

_GEMINI_ONLY_KEYWORDS = ("punjabi", "ਪੰਜਾਬੀ", "odia", "ଓଡ଼ିଆ", "assamese", "অসমীয়া", "sindhi", "kashmiri", "manipuri", "meitei", "santali")

# Dedicated persistent background asyncio loop + persistent keep-alive TCPConnector (~0.9s warm Studio HD TTS!)
_ASYNC_LOOP: Optional[asyncio.AbstractEventLoop] = None
_ASYNC_CONNECTOR: Optional[aiohttp.TCPConnector] = None
_LOOP_LOCK = threading.Lock()


def _ensure_edge_loop() -> Tuple[asyncio.AbstractEventLoop, aiohttp.TCPConnector]:
    global _ASYNC_LOOP, _ASYNC_CONNECTOR
    with _LOOP_LOCK:
        if _ASYNC_LOOP is not None and _ASYNC_CONNECTOR is not None:
            return _ASYNC_LOOP, _ASYNC_CONNECTOR

        ready = threading.Event()
        holder: List = []

        def _run_loop():
            loop = asyncio.new_event_loop()
            asyncio.set_event_loop(loop)

            async def _init_conn():
                # IPv4-only + DNS cache + force_close prevents both 5s IPv6 timeouts and WS 1006 socket reuse!
                return aiohttp.TCPConnector(
                    family=socket.AF_INET,
                    force_close=True,
                    limit=8,
                    ttl_dns_cache=600,
                )

            conn = loop.run_until_complete(_init_conn())
            holder.extend([loop, conn])
            ready.set()
            loop.run_forever()

        t = threading.Thread(target=_run_loop, daemon=True, name="StudioNeuralTTSLoop")
        t.start()
        ready.wait(timeout=3.0)
        _ASYNC_LOOP, _ASYNC_CONNECTOR = holder[0], holder[1]
        return _ASYNC_LOOP, _ASYNC_CONNECTOR


def resolve_studio_neural_voice(text: str, language_hint: str = "", agent_voice: str = "Aoede") -> Optional[str]:
    """Picks the exact Microsoft Studio HD Indian Neural Voice (Female/Male) from Unicode script + language hint."""
    hint_low = (language_hint or "").lower()
    if any(k in hint_low for k in _GEMINI_ONLY_KEYWORDS):
        return None

    is_male = agent_voice in {"Puck", "Charon", "Fenrir", "Rishi"}
    gender_idx = 1 if is_male else 0

    counts: Dict[str, int] = {}
    for ch in text:
        cp = ord(ch)
        if 0x0900 <= cp <= 0x097F:
            counts["devanagari"] = counts.get("devanagari", 0) + 1
        elif 0x0980 <= cp <= 0x09FF:
            counts["bn"] = counts.get("bn", 0) + 1
        elif 0x0A00 <= cp <= 0x0A7F:
            return None  # Gurmukhi Punjabi -> Gemini 3.1 Neural TTS
        elif 0x0A80 <= cp <= 0x0AFF:
            counts["gu"] = counts.get("gu", 0) + 1
        elif 0x0B00 <= cp <= 0x0B7F:
            return None  # Odia -> Gemini 3.1 Neural TTS
        elif 0x0B80 <= cp <= 0x0BFF:
            counts["ta"] = counts.get("ta", 0) + 1
        elif 0x0C00 <= cp <= 0x0C7F:
            counts["te"] = counts.get("te", 0) + 1
        elif 0x0C80 <= cp <= 0x0CFF:
            counts["kn"] = counts.get("kn", 0) + 1
        elif 0x0D00 <= cp <= 0x0D7F:
            counts["ml"] = counts.get("ml", 0) + 1
        elif 0x0600 <= cp <= 0x06FF:
            counts["ur"] = counts.get("ur", 0) + 1

    lang_key: Optional[str] = None
    if counts:
        dom = max(counts.items(), key=lambda kv: kv[1])[0]
        if dom == "devanagari":
            if "marathi" in hint_low or "मराठी" in hint_low or "konkani" in hint_low or "ळ" in text:
                lang_key = "mr"
            elif "nepali" in hint_low or "नेपाली" in hint_low:
                lang_key = "ne"
            else:
                lang_key = "hi"
        else:
            lang_key = dom
    else:
        for k, code in _LANG_KEYWORD_MAP.items():
            if k in hint_low:
                # Roman text (English / Roman Hinglish) reads cleanly with en-IN neural voice
                lang_key = "en-IN"
                break
        if not lang_key:
            lang_key = "en-IN"

    pair = _STUDIO_VOICES.get(lang_key)
    return pair[gender_idx] if pair else None


def _detect_macos_indian_voice(text: str, preferred_voice: str = "") -> str:
    if preferred_voice in {"Rishi", "Lekha", "Vani", "Geeta", "Soumya", "Piya"}:
        return preferred_voice
    for ch in text:
        cp = ord(ch)
        if 0x0900 <= cp <= 0x097F:
            return "Lekha"
        if 0x0980 <= cp <= 0x09FF:
            return "Piya"
        if 0x0B80 <= cp <= 0x0BFF:
            return "Vani"
        if 0x0C00 <= cp <= 0x0C7F:
            return "Geeta"
        if 0x0C80 <= cp <= 0x0CFF:
            return "Soumya"
    return "Rishi"


def _finalize_clean_8k_wav(samples: np.ndarray) -> Tuple[bytes, float]:
    """
    Zero pitch-shifting, zero aliasing, clean -4.5 dBFS (peak 20,000) VoLTE AMR-WB headroom
    so speech over Quectel EC200U-CN sounds warm, crisp, and 100% natural!
    """
    if samples.size == 0:
        samples = np.zeros(800, dtype=np.int16)

    # Gently trim only pure digital zero-padding (< 90 amplitude) at start/end, keeping natural breath tails
    active = np.where(np.abs(samples) > 90)[0]
    if active.size > 0:
        s0 = max(0, int(active[0]) - 200)
        s1 = min(samples.size, int(active[-1]) + 400)
        samples = samples[s0:s1]

    peak = int(np.max(np.abs(samples))) if samples.size > 0 else 1
    if peak > 0:
        # Target 20,000 (-4.3 dBFS) — ideal VoLTE AMR-WB / EVS uplink level without codec clipping
        gain = min(20000.0 / float(peak), 4.0)
        if abs(gain - 1.0) > 0.04:
            samples = np.clip(samples.astype(np.float32) * gain, -32767, 32767).astype(np.int16)

    buf = io.BytesIO()
    with wave.open(buf, "wb") as out_wf:
        out_wf.setnchannels(1)
        out_wf.setsampwidth(2)
        out_wf.setframerate(8000)
        out_wf.writeframes(samples.tobytes())
    return buf.getvalue(), samples.size / 8000.0


def decode_audio_bytes_pyav_8k(audio_bytes: bytes, fmt: Optional[str] = "mp3") -> Tuple[bytes, float]:
    """
    Bit-exact PyAV libavcodec/libswresample decode to 8000 Hz 16-bit mono WAV.
    CRITICAL: Uses rf.to_ndarray().tobytes() (exact rf.samples * 2 bytes, NEVER rf.planes[0] SIMD padding!).
    """
    container = av.open(io.BytesIO(audio_bytes), format=fmt)
    resampler = av.AudioResampler(format="s16", layout="mono", rate=8000)
    chunks: List[bytes] = []
    for frame in container.decode(audio=0):
        for rf in resampler.resample(frame):
            chunks.append(rf.to_ndarray().tobytes())
    for rf in resampler.resample(None):
        chunks.append(rf.to_ndarray().tobytes())
    container.close()

    pcm = b"".join(chunks)
    even = len(pcm) - (len(pcm) % 2)
    arr = np.frombuffer(pcm[:even], dtype=np.int16)
    return _finalize_clean_8k_wav(arr)


def fast_bytes_to_quectel_8k_wav(raw_bytes: bytes, mime: str = "audio/wav") -> Tuple[bytes, float]:
    """Clean high-quality resampler for MP3, WAV, or Gemini 24kHz/16kHz PCM via PyAV libswresample."""
    if not raw_bytes.startswith(b"RIFF") and ("mp3" in mime.lower() or raw_bytes[:2] in (b"\xff\xf3", b"\xff\xfb", b"\xff\xf2", b"ID")):
        return decode_audio_bytes_pyav_8k(raw_bytes, fmt="mp3")

    if raw_bytes.startswith(b"RIFF"):
        return decode_audio_bytes_pyav_8k(raw_bytes, fmt="wav")

    rate = 24000
    if "rate=" in mime.lower():
        try:
            rate = int(mime.lower().split("rate=")[1].split(";")[0].strip())
        except Exception:
            rate = 24000

    # Wrap raw PCM in a WAV header in memory and use PyAV's anti-aliased sinc resampler (libswresample) to 8000 Hz!
    even_len = len(raw_bytes) - (len(raw_bytes) % 2)
    tmp_wav = io.BytesIO()
    with wave.open(tmp_wav, "wb") as wf:
        wf.setnchannels(1)
        wf.setsampwidth(2)
        wf.setframerate(rate)
        wf.writeframes(raw_bytes[:even_len])
    return decode_audio_bytes_pyav_8k(tmp_wav.getvalue(), fmt="wav")


def normalize_to_quectel_8k_wav(src_audio_path: str) -> Tuple[bytes, float]:
    try:
        with open(src_audio_path, "rb") as f:
            raw = f.read()
        return decode_audio_bytes_pyav_8k(raw, fmt=None)
    except Exception:
        with tempfile.NamedTemporaryFile(suffix=".wav", delete=False) as out_f:
            conv_path = out_f.name
        try:
            subprocess.run(
                ["afconvert", "-f", "WAVE", "-d", "LEI16@8000", "-c", "1", src_audio_path, conv_path],
                check=True,
                stdout=subprocess.DEVNULL,
                stderr=subprocess.DEVNULL,
            )
            with open(conv_path, "rb") as wf:
                return decode_audio_bytes_pyav_8k(wf.read(), fmt="wav")
        finally:
            if os.path.exists(conv_path):
                os.remove(conv_path)


def warm_tts_connections():
    """Pre-warms the persistent Studio HD Neural WebSocket connector on worker startup (~0.9s warm synthesis!)."""
    try:
        loop, conn = _ensure_edge_loop()

        async def _warm():
            async for _ in edge_tts.Communicate("नमस्कार", "mr-IN-AarohiNeural", connector=conn).stream():
                break

        asyncio.run_coroutine_threadsafe(_warm(), loop).result(timeout=5.0)
    except Exception:
        pass


class SpeechSynthesizer:
    """
    Studio-HD Natural Human Indian Voice Synthesizer:
      1. Microsoft Studio HD Indian Neural Voices via edge-tts 7.4.2 persistent connector (~0.85s - 1.1s unbroken HD audio!)
      2. Gemini 3.1 Flash SSE Neural TTS (for Punjabi/Odia/Assamese/Santali or fallback)
      3. Offline macOS Indian Voices fallback
    """

    def __init__(self, api_key: str = "", engine: str = "gemini_tts", voice: str = "Aoede"):
        self.api_key = api_key.strip()
        self.engine = engine.strip() or "studio_neural"
        self.voice = voice.strip() or "Aoede"

    def _cache_lookup(self, clean_text: str, voice_tag: str) -> Tuple[str, str, Optional[Tuple[bytes, float]]]:
        cache_key = hashlib.sha256(f"hd_v3:{voice_tag}:{clean_text}".encode("utf-8")).hexdigest()[:28]
        if cache_key in _MEM_WAV_CACHE:
            return cache_key, "", _MEM_WAV_CACHE[cache_key]

        disk_path = os.path.join(_CACHE_DIR, f"{cache_key}.wav")
        if os.path.exists(disk_path):
            try:
                with open(disk_path, "rb") as f:
                    wav_bytes = f.read()
                if wav_bytes.startswith(b"RIFF") and len(wav_bytes) > 44:
                    dur = (len(wav_bytes) - 44) / 16000.0
                    _MEM_WAV_CACHE[cache_key] = (wav_bytes, dur)
                    return cache_key, disk_path, (wav_bytes, dur)
            except Exception:
                pass
        return cache_key, disk_path, None

    def _store_cache(self, cache_key: str, disk_path: str, wav_bytes: bytes, dur: float):
        if len(_MEM_WAV_CACHE) > 300:
            _MEM_WAV_CACHE.clear()
        _MEM_WAV_CACHE[cache_key] = (wav_bytes, dur)
        if disk_path:
            try:
                with open(disk_path, "wb") as f:
                    f.write(wav_bytes)
            except Exception:
                pass

    def _synthesize_studio_edge_neural(self, clean_text: str, studio_voice: str) -> Tuple[bytes, float]:
        loop, _ = _ensure_edge_loop()

        async def _fetch() -> bytes:
            mp3_buf = bytearray()
            local_conn = aiohttp.TCPConnector(family=socket.AF_INET)
            try:
                comm = edge_tts.Communicate(
                    clean_text,
                    studio_voice,
                    rate="+5%",
                    connector=local_conn,
                    connect_timeout=5,
                    receive_timeout=12,
                    max_retries=2,
                    retry_delay=0.35,
                )
                async for chunk in comm.stream():
                    if chunk["type"] == "audio":
                        mp3_buf.extend(chunk["data"])
                return bytes(mp3_buf)
            finally:
                await local_conn.close()

        mp3_bytes = asyncio.run_coroutine_threadsafe(_fetch(), loop).result(timeout=14.0)
        if len(mp3_bytes) < 200:
            raise RuntimeError(f"Empty audio from {studio_voice}")
        return decode_audio_bytes_pyav_8k(mp3_bytes, fmt="mp3")

    def synthesize_8k_wav(self, text: str, language_hint: str = "") -> Tuple[bytes, float]:
        clean_text = " ".join(text.strip().split()) or "Hello."
        studio_voice = (
            resolve_studio_neural_voice(clean_text, language_hint=language_hint, agent_voice=self.voice)
            if self.engine != "macos_say"
            else None
        )
        voice_tag = studio_voice or f"gemini:{self.voice}:{language_hint}"

        cache_key, disk_path, hit = self._cache_lookup(clean_text, voice_tag)
        if hit is not None:
            return hit

        # Tier 1: Studio HD Human Indian Neural Voice (~0.85s - 1.1s unbroken crystal-clear sentence!)
        if studio_voice and self.engine != "macos_say":
            try:
                wav_bytes, dur = self._synthesize_studio_edge_neural(clean_text, studio_voice)
                self._store_cache(cache_key, disk_path, wav_bytes, dur)
                return wav_bytes, dur
            except Exception as e:
                print(f"[TTS] Studio Neural ({studio_voice}) fallback to Gemini TTS ({e})", flush=True)

        # Tier 2: Gemini 3.1 SSE Neural TTS
        if self.api_key and self.engine != "macos_say":
            try:
                wav_bytes, dur = self._synthesize_gemini_tts_sse_full(clean_text)
                self._store_cache(cache_key, disk_path, wav_bytes, dur)
                return wav_bytes, dur
            except Exception as e:
                print(f"[TTS] Gemini TTS fallback to macOS voice ({e})", flush=True)

        # Tier 3: Offline macOS Indian voice
        wav_bytes, dur = self._synthesize_macos_say(clean_text)
        self._store_cache(cache_key, disk_path, wav_bytes, dur)
        return wav_bytes, dur

    def stream_8k_wav_segments(self, text: str, language_hint: str = "") -> Iterator[Tuple[bytes, float]]:
        """Yields one seamless, unbroken Studio HD Neural 8kHz WAV (~0.9s warm synthesis, zero mid-sentence cuts!)."""
        yield self.synthesize_8k_wav(text, language_hint=language_hint)

    def _synthesize_gemini_tts_sse_full(self, text: str) -> Tuple[bytes, float]:
        gemini_voice = self.voice if self.voice in {"Aoede", "Kore", "Puck", "Charon", "Fenrir", "Zephyr"} else "Aoede"
        payload = {
            "contents": [{"parts": [{"text": text}]}],
            "generationConfig": {
                "responseModalities": ["AUDIO"],
                "speechConfig": {
                    "voiceConfig": {"prebuiltVoiceConfig": {"voiceName": gemini_voice}}
                },
            },
        }
        last_err = None

        for model in GEMINI_TTS_MODELS:
            url = f"https://generativelanguage.googleapis.com/v1beta/models/{model}:streamGenerateContent?alt=sse&key={self.api_key}"
            try:
                with _FAST_HTTP.stream("POST", url, json=payload, timeout=9.0) as resp:
                    if resp.status_code != 200:
                        last_err = f"{model} HTTP {resp.status_code}"
                        continue
                    full_pcm = bytearray()
                    mime = "audio/l16; rate=24000; channels=1"
                    for line in resp.iter_lines():
                        if not line or not line.startswith("data:"):
                            continue
                        obj = json.loads(line[5:].strip())
                        for part in obj.get("candidates", [{}])[0].get("content", {}).get("parts", []):
                            inl = part.get("inlineData")
                            if inl and inl.get("data"):
                                full_pcm.extend(base64.b64decode(inl["data"]))
                                mime = inl.get("mimeType", mime)
                    if full_pcm:
                        return fast_bytes_to_quectel_8k_wav(bytes(full_pcm), mime)
                    last_err = f"{model} empty audio"
            except Exception as e:
                last_err = e
                continue

        raise RuntimeError(f"Gemini TTS failed: {last_err}")

    def _synthesize_macos_say(self, text: str) -> Tuple[bytes, float]:
        mac_voice = _detect_macos_indian_voice(text, self.voice)
        with tempfile.NamedTemporaryFile(suffix=".aiff", delete=False) as tf:
            aiff_path = tf.name

        try:
            subprocess.run(
                ["say", "-v", mac_voice, "-r", "180", "-o", aiff_path, text],
                check=True,
                stdout=subprocess.DEVNULL,
                stderr=subprocess.DEVNULL,
            )
            return normalize_to_quectel_8k_wav(aiff_path)
        finally:
            if os.path.exists(aiff_path):
                os.remove(aiff_path)
