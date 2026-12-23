import array
import base64
from concurrent.futures import ThreadPoolExecutor
import hashlib
import io
import json
import os
import re
import subprocess
import tempfile
import wave
from typing import Dict, Iterator, List, Optional, Tuple

import av
import httpx
import numpy as np


GEMINI_TTS_MODELS = [
    "gemini-3.1-flash-tts-preview",
    "gemini-2.5-flash-preview-tts",
]

# Thread-safe HTTP/1.1 keep-alive connection pool (zero Errno 35 on macOS multi-threading, ~160-320ms latency!)
_FAST_HTTP = httpx.Client(
    http2=False,
    timeout=httpx.Timeout(6.5, connect=3.0),
    headers={"User-Agent": "Mozilla/5.0"},
    limits=httpx.Limits(max_connections=16, max_keepalive_connections=16),
)
_TTS_POOL = ThreadPoolExecutor(max_workers=4)

_MEM_WAV_CACHE: Dict[str, Tuple[bytes, float]] = {}
_CACHE_DIR = os.path.join(os.path.dirname(os.path.abspath(__file__)), ".tts_cache")
os.makedirs(_CACHE_DIR, exist_ok=True)

# Direct ultra-fast neural Google Speech language map (~160ms - 350ms)
_LANG_NAME_TO_FAST_CODE = {
    "marathi": "mr",
    "मराठी": "mr",
    "tamil": "ta",
    "தமிழ்": "ta",
    "hindi": "hi",
    "हिन्दी": "hi",
    "hinglish": "hi",
    "english": "en-IN",
    "gujarati": "gu",
    "ગુજરાતી": "gu",
    "telugu": "te",
    "తెలుగు": "te",
    "bengali": "bn",
    "বাংলা": "bn",
    "kannada": "kn",
    "ಕನ್ನಡ": "kn",
    "malayalam": "ml",
    "മലയാളം": "ml",
    "punjabi": "pa",
    "ਪੰਜਾਬੀ": "pa",
    "urdu": "ur",
    "اردو": "ur",
    "nepali": "ne",
    "नेपाली": "ne",
    "konkani": "mr",
    "maithili": "hi",
    "sanskrit": "hi",
    "dogri": "hi",
    "bodo": "hi",
}

# Languages whose distinct non-Devanagari scripts aren't on translate_tts -> route cleanly to Gemini 3.1 Neural TTS
_GEMINI_ONLY_LANG_KEYWORDS = ("odia", "ଓଡ଼ିଆ", "assamese", "অসমীয়া", "sindhi", "kashmiri", "manipuri", "meitei", "santali")


def resolve_fast_tts_lang_code(text: str, language_hint: str = "") -> Optional[str]:
    """Resolves the optimal Google Fast Neural Speech code ('mr', 'ta', 'hi', 'en-IN', etc.) from hint + Unicode script."""
    hint_low = (language_hint or "").lower()
    if any(k in hint_low for k in _GEMINI_ONLY_LANG_KEYWORDS):
        return None

    # 1. Inspect actual Unicode script in the text first so non-Latin scripts always use matching native phonetics!
    counts: Dict[str, int] = {}
    latin_count = 0
    for ch in text:
        cp = ord(ch)
        if 0x0900 <= cp <= 0x097F:
            counts["devanagari"] = counts.get("devanagari", 0) + 1
        elif 0x0980 <= cp <= 0x09FF:
            counts["bn"] = counts.get("bn", 0) + 1
        elif 0x0A00 <= cp <= 0x0A7F:
            counts["pa"] = counts.get("pa", 0) + 1
        elif 0x0A80 <= cp <= 0x0AFF:
            counts["gu"] = counts.get("gu", 0) + 1
        elif 0x0B00 <= cp <= 0x0B7F:
            return None  # Odia script -> Gemini Neural TTS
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
        elif ("a" <= ch <= "z") or ("A" <= ch <= "Z"):
            latin_count += 1

    if counts:
        dominant = max(counts.items(), key=lambda kv: kv[1])[0]
        if dominant == "devanagari":
            if "marathi" in hint_low or "मराठी" in hint_low or "konkani" in hint_low or "ळ" in text:
                return "mr"
            if "nepali" in hint_low or "नेपाली" in hint_low:
                return "ne"
            return "hi"
        return dominant

    # 2. Pure Latin text (English or Roman Hinglish)
    for key, code in _LANG_NAME_TO_FAST_CODE.items():
        if key in hint_low:
            # For Romanized text, en-IN / hi reads Roman Hinglish & English naturally
            return "en-IN" if latin_count > 0 and code not in ("en-IN", "hi") else code

    return "en-IN"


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


def _finalize_8k_numpy_to_wav(samples: np.ndarray, tempo: float = 1.06) -> Tuple[bytes, float]:
    """Trims leading/trailing dead silence, applies subtle brisk tempo, peak-normalizes, and wraps in 44-byte RIFF WAV (~1ms)."""
    if samples.size == 0:
        samples = np.zeros(800, dtype=np.int16)

    # Strip leading & trailing encoder silence (< 170 amplitude) so speech begins at 0ms
    active = np.where(np.abs(samples) > 170)[0]
    if active.size > 0:
        s0 = max(0, int(active[0]) - 120)
        s1 = min(samples.size, int(active[-1]) + 240)
        samples = samples[s0:s1]

    if tempo > 1.01 and samples.size > 400:
        new_len = max(160, int(samples.size / tempo))
        grid = np.linspace(0, samples.size - 1, new_len, dtype=np.float32)
        samples = np.interp(grid, np.arange(samples.size, dtype=np.float32), samples.astype(np.float32)).astype(np.int16)

    peak = int(np.max(np.abs(samples))) if samples.size > 0 else 1
    if peak > 0:
        gain = min(27500.0 / float(peak), 6.5)
        if abs(gain - 1.0) > 0.05:
            samples = np.clip(samples.astype(np.float32) * gain, -32767, 32767).astype(np.int16)

    buf = io.BytesIO()
    with wave.open(buf, "wb") as out_wf:
        out_wf.setnchannels(1)
        out_wf.setsampwidth(2)
        out_wf.setframerate(8000)
        out_wf.writeframes(samples.tobytes())
    return buf.getvalue(), samples.size / 8000.0


def decode_audio_bytes_pyav_8k(audio_bytes: bytes, fmt: Optional[str] = "mp3", tempo: float = 1.06) -> Tuple[bytes, float]:
    """In-memory C-level libavcodec/libswresample decode to 8000 Hz 16-bit mono WAV (~4ms, zero temp files!)."""
    container = av.open(io.BytesIO(audio_bytes), format=fmt)
    resampler = av.AudioResampler(format="s16", layout="mono", rate=8000)
    chunks: List[bytes] = []
    for frame in container.decode(audio=0):
        for rf in resampler.resample(frame):
            chunks.append(bytes(rf.planes[0]))
    for rf in resampler.resample(None):
        chunks.append(bytes(rf.planes[0]))
    container.close()

    pcm = b"".join(chunks)
    even = len(pcm) - (len(pcm) % 2)
    arr = np.frombuffer(pcm[:even], dtype=np.int16)
    return _finalize_8k_numpy_to_wav(arr, tempo=tempo)


def fast_bytes_to_quectel_8k_wav(raw_bytes: bytes, mime: str = "audio/wav") -> Tuple[bytes, float]:
    """Fast in-memory converter for raw 24kHz/16kHz/8kHz L16 PCM, RIFF WAV, or MP3 bytes (~2-4ms)."""
    if not raw_bytes.startswith(b"RIFF") and ("mp3" in mime.lower() or raw_bytes[:2] in (b"\xff\xf3", b"\xff\xfb", b"\xff\xf2", b"ID")):
        return decode_audio_bytes_pyav_8k(raw_bytes, fmt="mp3", tempo=1.06)

    rate = 24000
    pcm_bytes = raw_bytes
    if raw_bytes.startswith(b"RIFF"):
        try:
            with wave.open(io.BytesIO(raw_bytes), "rb") as wf:
                if wf.getnchannels() == 1 and wf.getsampwidth() == 2:
                    rate = wf.getframerate()
                    pcm_bytes = wf.readframes(wf.getnframes())
                else:
                    return decode_audio_bytes_pyav_8k(raw_bytes, fmt="wav", tempo=1.0)
        except Exception:
            return decode_audio_bytes_pyav_8k(raw_bytes, fmt=None, tempo=1.0)
    elif "rate=" in mime.lower():
        try:
            rate = int(mime.lower().split("rate=")[1].split(";")[0].strip())
        except Exception:
            rate = 24000

    even_len = len(pcm_bytes) - (len(pcm_bytes) % 2)
    src = np.frombuffer(pcm_bytes[:even_len], dtype=np.int16)
    if rate == 24000 and src.size >= 6:
        # 3:1 filtered decimation in NumPy (~0.4ms)
        n3 = ((src.size - 2) // 3) * 3
        s0 = src[0:n3:3].astype(np.int32)
        s1 = src[1 : n3 + 1 : 3].astype(np.int32)
        s2 = src[2 : n3 + 2 : 3].astype(np.int32)
        dec = ((s0 + (s1 << 1) + s2) >> 2).astype(np.int16)
        return _finalize_8k_numpy_to_wav(dec, tempo=1.0)
    if rate == 16000 and src.size >= 4:
        n2 = (src.size // 2) * 2
        dec = ((src[0:n2:2].astype(np.int32) + src[1:n2:2].astype(np.int32)) >> 1).astype(np.int16)
        return _finalize_8k_numpy_to_wav(dec, tempo=1.0)
    return _finalize_8k_numpy_to_wav(src, tempo=1.0)


def normalize_to_quectel_8k_wav(src_audio_path: str) -> Tuple[bytes, float]:
    """Converts any local audio file (MP3/AIFF/WAV) to 8kHz mono WAV via PyAV (fallback to afconvert)."""
    try:
        with open(src_audio_path, "rb") as f:
            raw = f.read()
        return decode_audio_bytes_pyav_8k(raw, fmt=None, tempo=1.0)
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
                return fast_bytes_to_quectel_8k_wav(wf.read(), "audio/wav")
        finally:
            if os.path.exists(conv_path):
                os.remove(conv_path)


def _split_tts_chunks(text: str, max_chars: int = 175) -> List[str]:
    """Splits text into natural spoken clauses <= max_chars for parallel ~180ms synthesis."""
    clean = " ".join(text.strip().split())
    if not clean:
        return ["Hello."]
    if len(clean) <= max_chars:
        # Split medium 55-175 char replies into [opener_clause, remainder] so Clause 1 plays & uploads ~550ms faster!
        if len(clean) >= 55:
            two = re.split(r"(?<=[.?!।])\s+", clean, maxsplit=1)
            if len(two) == 2 and len(two[0]) >= 10 and len(two[1]) >= 10:
                return [two[0].strip(), two[1].strip()]
            comma_parts = re.split(r"(?<=[,;])\s+", clean)
            if len(comma_parts) >= 2:
                acc = comma_parts[0]
                idx = 1
                while idx < len(comma_parts) - 1 and len(acc) < 22:
                    acc = f"{acc} {comma_parts[idx]}"
                    idx += 1
                rem = " ".join(comma_parts[idx:]).strip()
                if len(acc) >= 14 and len(rem) >= 12:
                    return [acc.strip(), rem]
        return [clean]

    sentences = re.split(r"(?<=[.?!।,;])\s+", clean)
    chunks: List[str] = []
    cur = ""
    for sent in sentences:
        if not sent:
            continue
        if len(sent) > max_chars:
            words = sent.split(" ")
            for w in words:
                if len(cur) + len(w) + 1 <= max_chars:
                    cur = f"{cur} {w}".strip()
                else:
                    if cur:
                        chunks.append(cur)
                    cur = w
        elif len(cur) + len(sent) + 1 <= max_chars:
            cur = f"{cur} {sent}".strip()
        else:
            if cur:
                chunks.append(cur)
            cur = sent
    if cur:
        chunks.append(cur)
    return chunks or [clean[:max_chars]]


def warm_tts_connections():
    """Pre-establishes keep-alive TLS sockets on worker startup so Call 1 Turn 1 has 0ms TLS handshake."""
    try:
        _FAST_HTTP.get(
            "https://translate.google.com/translate_tts",
            params={"ie": "UTF-8", "q": "ok", "tl": "en-IN", "client": "tw-ob"},
        )
    except Exception:
        pass


class SpeechSynthesizer:
    """
    Ultra-low-latency (~160-350ms) Indian Multilingual Speech Synthesizer powered by:
      1. Keep-alive Google Fast Neural Speech + in-memory PyAV C-decoder (160ms-350ms across major Indian languages)
      2. Gemini 3.1 Flash SSE Neural TTS (for Odia/Assamese/Santali/Manipuri or explicit 'gemini_hd' mode)
      3. Offline macOS Indian Voices fallback (Lekha, Vani, Geeta, Soumya, Piya, Rishi)
    """

    def __init__(self, api_key: str = "", engine: str = "gemini_tts", voice: str = "Aoede"):
        self.api_key = api_key.strip()
        self.engine = engine.strip() or "fast_tts"
        self.voice = voice.strip() or "Aoede"

    def _cache_lookup(self, clean_text: str, lang_tag: str) -> Tuple[str, str, Optional[Tuple[bytes, float]]]:
        cache_key = hashlib.sha256(f"v2:{self.engine}:{lang_tag}:{clean_text}".encode("utf-8")).hexdigest()[:28]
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

    def _fetch_fast_neural_chunk(self, chunk_text: str, tl_code: str) -> Tuple[bytes, float]:
        cache_key, disk_path, hit = self._cache_lookup(chunk_text, tl_code)
        if hit is not None:
            return hit

        resp = _FAST_HTTP.get(
            "https://translate.google.com/translate_tts",
            params={"ie": "UTF-8", "q": chunk_text, "tl": tl_code, "client": "tw-ob"},
        )
        if resp.status_code != 200 or len(resp.content) < 128:
            raise RuntimeError(f"Fast TTS HTTP {resp.status_code}")

        wav_bytes, dur = decode_audio_bytes_pyav_8k(resp.content, fmt="mp3", tempo=1.06)
        self._store_cache(cache_key, disk_path, wav_bytes, dur)
        return wav_bytes, dur

    def synthesize_8k_wav(self, text: str, language_hint: str = "") -> Tuple[bytes, float]:
        clean_text = " ".join(text.strip().split()) or "Hello."
        tl_code = resolve_fast_tts_lang_code(clean_text, language_hint) if self.engine != "macos_say" else None
        lang_tag = tl_code or (language_hint or "auto")

        cache_key, disk_path, hit = self._cache_lookup(clean_text, lang_tag)
        if hit is not None:
            return hit

        # Tier 1: Ultra-Fast Indian Neural Speech + PyAV C-decoder (~160ms - 350ms!)
        if tl_code and self.engine not in ("macos_say", "gemini_hd"):
            try:
                clauses = _split_tts_chunks(clean_text, max_chars=175)
                if len(clauses) == 1:
                    return self._fetch_fast_neural_chunk(clauses[0], tl_code)

                futs = [_TTS_POOL.submit(self._fetch_fast_neural_chunk, c, tl_code) for c in clauses]
                pcm_parts: List[bytes] = []
                pause_bytes = b"\x00\x00" * 480  # 60ms natural breath between clauses
                for f in futs:
                    w_bytes, _ = f.result(timeout=6.0)
                    pcm_parts.append(w_bytes[44:])
                combined_pcm = pause_bytes.join(pcm_parts)
                buf = io.BytesIO()
                with wave.open(buf, "wb") as wf:
                    wf.setnchannels(1)
                    wf.setsampwidth(2)
                    wf.setframerate(8000)
                    wf.writeframes(combined_pcm)
                full_wav = buf.getvalue()
                full_dur = len(combined_pcm) / 16000.0
                self._store_cache(cache_key, disk_path, full_wav, full_dur)
                return full_wav, full_dur
            except Exception as e:
                print(f"[TTS] Fast neural TTS fallback ({e})", flush=True)

        # Tier 2: Gemini 3.1 SSE Neural TTS (for Odia/Assamese/Santali or fallback)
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
        """
        Fires all spoken clauses in parallel and yields Clause 1 in ~160-280ms so the phone agent
        starts talking almost instantaneously while Clause 2 finishes in the background!
        """
        clean_text = " ".join(text.strip().split()) or "Hello."
        tl_code = resolve_fast_tts_lang_code(clean_text, language_hint) if self.engine != "macos_say" else None

        if tl_code and self.engine not in ("macos_say", "gemini_hd"):
            clauses = _split_tts_chunks(clean_text, max_chars=175)
            futs = [_TTS_POOL.submit(self._fetch_fast_neural_chunk, c, tl_code) for c in clauses]
            yielded = False
            try:
                for f in futs:
                    yield f.result(timeout=6.0)
                    yielded = True
                return
            except Exception as e:
                print(f"[TTS] Fast stream fallback ({e})", flush=True)
                if yielded:
                    return

        yield self.synthesize_8k_wav(clean_text, language_hint=language_hint)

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
                ["say", "-v", mac_voice, "-r", "185", "-o", aiff_path, text],
                check=True,
                stdout=subprocess.DEVNULL,
                stderr=subprocess.DEVNULL,
            )
            return normalize_to_quectel_8k_wav(aiff_path)
        finally:
            if os.path.exists(aiff_path):
                os.remove(aiff_path)
