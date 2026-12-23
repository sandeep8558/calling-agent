import io
import os
import threading
import urllib.request
import wave
from typing import Optional, Tuple

import av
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
        cfg.silero_vad.threshold = 0.34
        cfg.silero_vad.min_silence_duration = 0.22
        cfg.silero_vad.min_speech_duration = 0.14
        cfg.sample_rate = 16000
        _VAD_INSTANCE = sherpa_onnx.VoiceActivityDetector(cfg, buffer_size_in_seconds=20)
        return _VAD_INSTANCE
    except Exception:
        return None


def _encode_pcm8k_to_mp3(samples_8k: np.ndarray) -> Tuple[bytes, str]:
    """Encodes 8kHz int16 mono NumPy array to tiny 16kbps MP3 in memory (~1.5ms via PyAV C codec)."""
    try:
        out_buf = io.BytesIO()
        container = av.open(out_buf, mode="w", format="mp3")
        stream = container.add_stream("libmp3lame", rate=8000)
        stream.bit_rate = 16000

        frame = av.AudioFrame.from_ndarray(samples_8k.reshape(1, -1), format="s16", layout="mono")
        frame.sample_rate = 8000
        for pkt in stream.encode(frame):
            container.mux(pkt)
        for pkt in stream.encode(None):
            container.mux(pkt)
        container.close()
        mp3_bytes = out_buf.getvalue()
        if len(mp3_bytes) > 64:
            return mp3_bytes, "audio/mp3"
    except Exception:
        pass

    wav_buf = io.BytesIO()
    with wave.open(wav_buf, "wb") as wf:
        wf.setnchannels(1)
        wf.setsampwidth(2)
        wf.setframerate(8000)
        wf.writeframes(samples_8k.tobytes())
    return wav_buf.getvalue(), "audio/wav"


def prepare_caller_audio(wav_bytes: bytes) -> Tuple[bool, bytes, str, float, int, int]:
    """
    Runs Sherpa-ONNX Silero Neural VAD on 8kHz caller WAV, strips leading/trailing silence,
    and compresses to in-memory 16kbps MP3 via PyAV (~4ms total on CPU).
    Returns: (has_speech, payload_bytes, mime_type, trimmed_dur_sec, peak, rms)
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

    if peak < 850 and rms < 95:
        return False, b"", "audio/wav", 0.0, peak, rms

    speech_start_8k: Optional[int] = None
    speech_end_8k: Optional[int] = None

    with _VAD_LOCK:
        vad = _get_silero_vad()
        if vad is not None and rate == 8000:
            try:
                vad.reset()
                # Upsample 8kHz -> 16kHz in 0.03ms for Silero VAD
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
                    # Only treat as pure noise if amplitude was also relatively low
                    if peak < 2200 or rms < 190:
                        return False, b"", "audio/wav", 0.0, peak, rms
                else:
                    first_16k = segs[0][0]
                    last_16k = segs[-1][0] + segs[-1][1]
                    speech_start_8k = max(0, (first_16k // 2) - int(0.16 * 8000))
                    speech_end_8k = min(len(samples), (last_16k // 2) + int(0.22 * 8000))
            except Exception:
                pass

    if speech_start_8k is None or speech_end_8k is None or speech_end_8k <= speech_start_8k:
        # Fast NumPy energy-envelope fallback trim
        abs_s = np.abs(samples)
        active = np.where(abs_s > max(420, int(peak * 0.12)))[0]
        if len(active) == 0:
            return False, b"", "audio/wav", 0.0, peak, rms
        speech_start_8k = max(0, int(active[0]) - int(0.15 * rate))
        speech_end_8k = min(len(samples), int(active[-1]) + int(0.20 * rate))

    trimmed = samples[speech_start_8k:speech_end_8k]
    if len(trimmed) < int(0.12 * rate):
        return False, b"", "audio/wav", 0.0, peak, rms

    payload_bytes, mime = _encode_pcm8k_to_mp3(trimmed)
    return True, payload_bytes, mime, len(trimmed) / float(rate), peak, rms
