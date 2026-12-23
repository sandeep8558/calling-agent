import array
import base64
import hashlib
import io
import json
import os
import subprocess
import tempfile
import wave
from typing import Dict, Iterator, Tuple

import requests


GEMINI_TTS_MODELS = [
    "gemini-3.1-flash-tts-preview",
    "gemini-2.5-flash-preview-tts",
]

# Persistent keep-alive session + RAM/Disk cache so greetings & common replies play in 0ms!
_TTS_HTTP = requests.Session()
_TTS_HTTP.headers.update({"Content-Type": "application/json"})
_MEM_WAV_CACHE: Dict[str, Tuple[bytes, float]] = {}
_CACHE_DIR = os.path.join(os.path.dirname(os.path.abspath(__file__)), ".tts_cache")
os.makedirs(_CACHE_DIR, exist_ok=True)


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


def _pcm_samples_to_8k_wav(samples_8k: array.array) -> Tuple[bytes, float]:
    """Peak-normalizes 8000Hz 16-bit mono samples in C-array speed (~2ms) and wraps in pure 44-byte RIFF WAV."""
    n = len(samples_8k)
    if n == 0:
        samples_8k = array.array("h", [0] * 800)
        n = 800

    peak = 1
    for s in samples_8k:
        a = -s if s < 0 else s
        if a > peak:
            peak = a

    gain = min(27500.0 / peak, 6.5)
    if abs(gain - 1.0) > 0.05:
        boosted = array.array(
            "h",
            (max(-32767, min(32767, int(s * gain))) for s in samples_8k),
        )
    else:
        boosted = samples_8k

    buf = io.BytesIO()
    with wave.open(buf, "wb") as out_wf:
        out_wf.setnchannels(1)
        out_wf.setsampwidth(2)
        out_wf.setframerate(8000)
        out_wf.writeframes(boosted.tobytes())
    return buf.getvalue(), n / 8000.0


def fast_bytes_to_quectel_8k_wav(raw_bytes: bytes, mime: str = "audio/wav") -> Tuple[bytes, float]:
    """In-memory fast path for Gemini 24kHz/16kHz/8kHz PCM or WAV (~3ms, zero subprocess/disk I/O!)."""
    rate = 24000
    pcm_bytes = raw_bytes

    if raw_bytes.startswith(b"RIFF"):
        try:
            with wave.open(io.BytesIO(raw_bytes), "rb") as wf:
                if wf.getnchannels() == 1 and wf.getsampwidth() == 2:
                    rate = wf.getframerate()
                    pcm_bytes = wf.readframes(wf.getnframes())
                else:
                    pcm_bytes = b""
        except Exception:
            pcm_bytes = b""
    elif "rate=" in mime.lower():
        try:
            rate = int(mime.lower().split("rate=")[1].split(";")[0].strip())
        except Exception:
            rate = 24000

    if pcm_bytes and rate in (24000, 16000, 8000):
        even_len = len(pcm_bytes) - (len(pcm_bytes) % 2)
        src = array.array("h")
        src.frombytes(pcm_bytes[:even_len])

        if rate == 24000:
            # 3:1 filtered decimation (24000 Hz -> 8000 Hz)
            total = len(src)
            dec = array.array(
                "h",
                (
                    (src[i - 1] + (src[i] << 1) + src[i + 1]) >> 2
                    for i in range(1, total - 1, 3)
                ),
            )
            return _pcm_samples_to_8k_wav(dec)
        if rate == 16000:
            total = len(src)
            dec = array.array("h", ((src[i] + src[i + 1]) >> 1 for i in range(0, total - 1, 2)))
            return _pcm_samples_to_8k_wav(dec)
        return _pcm_samples_to_8k_wav(src)

    # Fallback via macOS afconvert for non-standard sample rates
    with tempfile.NamedTemporaryFile(suffix=".wav", delete=False) as tf:
        src_path = tf.name
        tf.write(raw_bytes)
    try:
        return normalize_to_quectel_8k_wav(src_path)
    finally:
        if os.path.exists(src_path):
            os.remove(src_path)


def normalize_to_quectel_8k_wav(source_wav_path: str) -> Tuple[bytes, float]:
    """Converts any WAV/AIFF file into a clean 44-byte RIFF 8000Hz 16-bit Mono WAV normalized for VoLTE uplink."""
    with tempfile.NamedTemporaryFile(suffix=".wav", delete=False) as tmp_conv:
        conv_path = tmp_conv.name

    try:
        subprocess.run(
            ["afconvert", "-f", "WAVE", "-d", "LEI16@8000", "-c", "1", source_wav_path, conv_path],
            check=True,
            stdout=subprocess.DEVNULL,
            stderr=subprocess.DEVNULL,
        )
        with wave.open(conv_path, "rb") as wf:
            pcm = wf.readframes(wf.getnframes())
        arr = array.array("h")
        arr.frombytes(pcm[: len(pcm) - (len(pcm) % 2)])
        return _pcm_samples_to_8k_wav(arr)
    finally:
        if os.path.exists(conv_path):
            os.remove(conv_path)


class SpeechSynthesizer:
    """Synthesizes speech using Gemini Neural TTS with persistent keep-alive, disk/RAM cache, & macOS fallback."""

    def __init__(self, api_key: str = "", engine: str = "gemini_tts", voice: str = "Aoede"):
        self.api_key = api_key.strip()
        self.engine = engine.strip() or "gemini_tts"
        self.voice = voice.strip() or "Aoede"

    def _cache_lookup(self, clean_text: str) -> Tuple[str, str, Tuple[bytes, float] | None]:
        cache_key = hashlib.sha256(f"{self.engine}:{self.voice}:{clean_text}".encode("utf-8")).hexdigest()[:28]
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

    def synthesize_8k_wav(self, text: str) -> Tuple[bytes, float]:
        clean_text = " ".join(text.strip().split()) or "Hello."
        cache_key, disk_path, hit = self._cache_lookup(clean_text)
        if hit is not None:
            return hit

        if self.engine == "gemini_tts" and self.api_key:
            try:
                wav_bytes, dur = self._synthesize_gemini_tts_sse_full(clean_text)
                self._store_cache(cache_key, disk_path, wav_bytes, dur)
                return wav_bytes, dur
            except Exception as e:
                print(f"[TTS] Gemini TTS fallback to macOS voice ({e})", flush=True)

        wav_bytes, dur = self._synthesize_macos_say(clean_text)
        self._store_cache(cache_key, disk_path, wav_bytes, dur)
        return wav_bytes, dur

    def stream_8k_wav_segments(self, text: str) -> Iterator[Tuple[bytes, float]]:
        """
        Streams Gemini 3.1 Flash TTS over SSE (:streamGenerateContent?alt=sse), yielding the first
        8kHz WAV segment at ~1.3s on a natural speech pause valley so the caller hears an immediate
        reply while the remainder finishes streaming in the background.
        """
        clean_text = " ".join(text.strip().split()) or "Hello."
        cache_key, disk_path, hit = self._cache_lookup(clean_text)
        if hit is not None:
            yield hit
            return

        if self.engine == "gemini_tts" and self.api_key:
            yielded_any = False
            try:
                full_pcm = bytearray()
                seg_pcm = bytearray()
                stream_mime = "audio/l16; rate=24000; channels=1"
                first_emitted = False

                for chunk_bytes, mime in self._iter_gemini_sse_pcm(clean_text):
                    stream_mime = mime or stream_mime
                    full_pcm.extend(chunk_bytes)
                    seg_pcm.extend(chunk_bytes)

                    # Once >= 1.35s of 24kHz PCM (64,800 bytes) arrives, split cleanly at the next quiet breath/pause frame
                    if not first_emitted and len(seg_pcm) >= 64800:
                        is_quiet = self._frame_peak(chunk_bytes) < 950
                        if is_quiet or len(seg_pcm) >= 115200:
                            wav_seg, dur_seg = fast_bytes_to_quectel_8k_wav(bytes(seg_pcm), stream_mime)
                            seg_pcm.clear()
                            first_emitted = True
                            yielded_any = True
                            yield wav_seg, dur_seg

                if len(seg_pcm) >= 960:
                    wav_rem, dur_rem = fast_bytes_to_quectel_8k_wav(bytes(seg_pcm), stream_mime)
                    yielded_any = True
                    yield wav_rem, dur_rem

                if full_pcm:
                    full_wav, full_dur = fast_bytes_to_quectel_8k_wav(bytes(full_pcm), stream_mime)
                    self._store_cache(cache_key, disk_path, full_wav, full_dur)
                if yielded_any:
                    return
            except Exception as e:
                print(f"[TTS] Gemini SSE TTS fallback ({e})", flush=True)
                if yielded_any:
                    return

        wav_bytes, dur = self._synthesize_macos_say(clean_text)
        self._store_cache(cache_key, disk_path, wav_bytes, dur)
        yield wav_bytes, dur

    @staticmethod
    def _frame_peak(pcm_chunk: bytes) -> int:
        even = len(pcm_chunk) - (len(pcm_chunk) % 2)
        if even <= 0:
            return 0
        arr = array.array("h")
        arr.frombytes(pcm_chunk[:even])
        return max(abs(min(arr)), abs(max(arr)))

    def _store_cache(self, cache_key: str, disk_path: str, wav_bytes: bytes, dur: float):
        if len(_MEM_WAV_CACHE) > 250:
            _MEM_WAV_CACHE.clear()
        _MEM_WAV_CACHE[cache_key] = (wav_bytes, dur)
        if disk_path:
            try:
                with open(disk_path, "wb") as f:
                    f.write(wav_bytes)
            except Exception:
                pass

    def _iter_gemini_sse_pcm(self, text: str) -> Iterator[Tuple[bytes, str]]:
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
                with _TTS_HTTP.post(url, json=payload, stream=True, timeout=(3.5, 9.0)) as resp:
                    if resp.status_code != 200:
                        last_err = f"{model} HTTP {resp.status_code}"
                        continue
                    got_audio = False
                    for line in resp.iter_lines():
                        if not line or not line.startswith(b"data:"):
                            continue
                        obj = json.loads(line[5:].strip())
                        for part in obj.get("candidates", [{}])[0].get("content", {}).get("parts", []):
                            inl = part.get("inlineData")
                            if inl and inl.get("data"):
                                got_audio = True
                                yield base64.b64decode(inl["data"]), inl.get("mimeType", "audio/l16; rate=24000")
                    if got_audio:
                        return
                    last_err = f"{model} returned empty audio stream"
            except Exception as e:
                last_err = e
                continue

        raise RuntimeError(f"Gemini TTS failed: {last_err}")

    def _synthesize_gemini_tts_sse_full(self, text: str) -> Tuple[bytes, float]:
        full_pcm = bytearray()
        mime = "audio/l16; rate=24000; channels=1"
        for chunk, m in self._iter_gemini_sse_pcm(text):
            full_pcm.extend(chunk)
            mime = m or mime
        if not full_pcm:
            raise RuntimeError("Empty PCM stream from Gemini TTS")
        return fast_bytes_to_quectel_8k_wav(bytes(full_pcm), mime)

    def _synthesize_macos_say(self, text: str) -> Tuple[bytes, float]:
        mac_voice = _detect_macos_indian_voice(text, self.voice)
        with tempfile.NamedTemporaryFile(suffix=".aiff", delete=False) as tf:
            aiff_path = tf.name

        try:
            subprocess.run(
                ["say", "-v", mac_voice, "-r", "182", "-o", aiff_path, text],
                check=True,
                stdout=subprocess.DEVNULL,
                stderr=subprocess.DEVNULL,
            )
            return normalize_to_quectel_8k_wav(aiff_path)
        finally:
            if os.path.exists(aiff_path):
                os.remove(aiff_path)
