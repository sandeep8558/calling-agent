import io
import os
import threading
import urllib.request
import wave
from typing import Optional, Tuple

import numpy as np

try:
    import sherpa_onnx
except Exception:
    sherpa_onnx = None


_MODEL_DIR = os.path.join(os.path.dirname(os.path.abspath(__file__)), "models")
_SILERO_PATH = os.path.join(_MODEL_DIR, "silero_vad.onnx")
_SILERO_URL = "https://github.com/snakers4/silero-vad/raw/master/src/silero_vad/data/silero_vad.onnx"

_VAD_LOCK = threading.Lock()
_VAD_INSTANCE = None


def _get_silero_vad():
    global _VAD_INSTANCE
    if _VAD_INSTANCE is not None:
        return _VAD_INSTANCE
    if sherpa_onnx is None:
        return None

    os.makedirs(_MODEL_DIR, exist_ok=True)
    if not os.path.exists(_SILERO_PATH):
        try:
            urllib.request.urlretrieve(_SILERO_URL, _SILERO_PATH)
        except Exception:
            return None

    try:
        cfg = sherpa_onnx.VadModelConfig()
        cfg.silero_vad.model = _SILERO_PATH
        cfg.silero_vad.threshold = 0.32
        cfg.silero_vad.min_silence_duration = 0.25
        cfg.silero_vad.min_speech_duration = 0.14
        cfg.sample_rate = 16000
        _VAD_INSTANCE = sherpa_onnx.VoiceActivityDetector(cfg, buffer_size_in_seconds=20)
        return _VAD_INSTANCE
    except Exception:
        return None


def prepare_caller_audio(wav_bytes: bytes) -> Tuple[bool, bytes, str, float, int, int]:
    """
    Runs Sherpa-ONNX Silero Neural VAD on 8kHz caller WAV, strips dead leading/trailing silence
    while preserving generous 220ms/280ms consonant padding, and outputs 100% LOSSLESS 16-bit PCM WAV
    so Gemini hears every Marathi/Tamil/Hindi consonant clearly (~3ms total on CPU).
    Returns: (has_speech, lossless_wav_bytes, "audio/wav", trimmed_dur_sec, peak, rms)
    """
    try:
        with wave.open(io.BytesIO(wav_bytes), "rb") as wf:
            rate = wf.getframerate() or 8000
            pcm = wf.readframes(wf.getnframes())
    except Exception:
        return False, b"", "audio/wav", 0.0, 0, 0

    even = len(pcm) - (len(pcm) % 2)
    if even < 320:
        return False, b"", "audio/wav", 0.0, 0, 0

    samples = np.frombuffer(pcm[:even], dtype=np.int16)
    peak = int(np.max(np.abs(samples)))
    rms = int(np.sqrt(np.mean(samples.astype(np.float32) ** 2)))

    if peak < 850 and rms < 90:
        return False, b"", "audio/wav", 0.0, peak, rms

    speech_start_8k: Optional[int] = None
    speech_end_8k: Optional[int] = None

    with _VAD_LOCK:
        vad = _get_silero_vad()
        if vad is not None and rate == 8000:
            try:
                vad.reset()
                f16 = np.repeat(samples.astype(np.float32) / 32768.0, 2)
                win = 512
                for idx in range(0, len(f16), win):
                    chunk = f16[idx : idx + win]
                    if len(chunk) < win:
                        chunk = np.pad(chunk, (0, win - len(chunk)))
                    vad.accept_waveform(chunk.tolist())
                vad.flush()

                segs = []
                while not vad.empty():
                    seg = vad.front
                    segs.append((int(seg.start), len(seg.samples)))
                    vad.pop()

                if not segs:
                    if peak < 2000 or rms < 175:
                        return False, b"", "audio/wav", 0.0, peak, rms
                else:
                    first_16k = segs[0][0]
                    last_16k = segs[-1][0] + segs[-1][1]
                    speech_start_8k = max(0, (first_16k // 2) - int(0.22 * 8000))
                    speech_end_8k = min(len(samples), (last_16k // 2) + int(0.28 * 8000))
            except Exception:
                pass

    if speech_start_8k is None or speech_end_8k is None or speech_end_8k <= speech_start_8k:
        abs_s = np.abs(samples)
        active = np.where(abs_s > max(380, int(peak * 0.10)))[0]
        if len(active) == 0:
            return False, b"", "audio/wav", 0.0, peak, rms
        speech_start_8k = max(0, int(active[0]) - int(0.22 * rate))
        speech_end_8k = min(len(samples), int(active[-1]) + int(0.28 * rate))

    trimmed = samples[speech_start_8k:speech_end_8k]
    if len(trimmed) < int(0.14 * rate):
        return False, b"", "audio/wav", 0.0, peak, rms

    wav_buf = io.BytesIO()
    with wave.open(wav_buf, "wb") as wf:
        wf.setnchannels(1)
        wf.setsampwidth(2)
        wf.setframerate(rate)
        wf.writeframes(trimmed.tobytes())
    return True, wav_buf.getvalue(), "audio/wav", len(trimmed) / float(rate), peak, rms
