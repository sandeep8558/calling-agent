import base64
import io
import json
import os
import struct
import subprocess
import tempfile
import urllib.request
import wave
from typing import Tuple


GEMINI_TTS_MODELS = [
    "gemini-3.8-flash-lite-tts",
    "gemini-3.8-flash-tts",
    "gemini-2.5-flash-preview-tts",
]


def _detect_macos_indian_voice(text: str, preferred_voice: str = "") -> str:
    if preferred_voice in {"Rishi", "Lekha", "Vani", "Geeta", "Soumya", "Piya"}:
        return preferred_voice
    for ch in text:
        cp = ord(ch)
        if 0x0900 <= cp <= 0x097F:  # Devanagari (Hindi, Marathi, Konkani, Nepali, Maithili, Sanskrit, Dogri, Bodo, Sindhi)
            return "Lekha"
        if 0x0980 <= cp <= 0x09FF:  # Bengali, Assamese, Manipuri
            return "Piya"
        if 0x0B80 <= cp <= 0x0BFF:  # Tamil
            return "Vani"
        if 0x0C00 <= cp <= 0x0C7F:  # Telugu
            return "Geeta"
        if 0x0C80 <= cp <= 0x0CFF:  # Kannada
            return "Soumya"
    return "Rishi"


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
            nframes = wf.getnframes()
            pcm = wf.readframes(nframes)
            duration = nframes / 8000.0

        samples = list(struct.unpack(f"<{len(pcm) // 2}h", pcm))
        peak = max((abs(s) for s in samples), default=1)
        gain = min(27500.0 / max(peak, 1), 6.5)
        boosted = [max(-32767, min(32767, int(s * gain))) for s in samples]
        pcm_boosted = struct.pack(f"<{len(boosted)}h", *boosted)

        buf = io.BytesIO()
        with wave.open(buf, "wb") as out_wf:
            out_wf.setnchannels(1)
            out_wf.setsampwidth(2)
            out_wf.setframerate(8000)
            out_wf.writeframes(pcm_boosted)
        return buf.getvalue(), duration
    finally:
        if os.path.exists(conv_path):
            os.remove(conv_path)


class SpeechSynthesizer:
    """Synthesizes speech using Gemini Neural TTS with ultra-fast macOS Indian voice fallback."""

    def __init__(self, api_key: str = "", engine: str = "gemini_tts", voice: str = "Aoede"):
        self.api_key = api_key.strip()
        self.engine = engine.strip() or "gemini_tts"
        self.voice = voice.strip() or "Aoede"

    def synthesize_8k_wav(self, text: str) -> Tuple[bytes, float]:
        clean_text = " ".join(text.strip().split())
        if not clean_text:
            clean_text = "Hello."

        if self.engine == "gemini_tts" and self.api_key:
            try:
                return self._synthesize_gemini_tts(clean_text)
            except Exception as e:
                print(f"[TTS] Gemini TTS fallback to macOS voice ({e})", flush=True)

        return self._synthesize_macos_say(clean_text)

    def _synthesize_gemini_tts(self, text: str) -> Tuple[bytes, float]:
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
        body = json.dumps(payload).encode("utf-8")
        last_err = None

        for model in GEMINI_TTS_MODELS:
            url = f"https://generativelanguage.googleapis.com/v1beta/models/{model}:generateContent?key={self.api_key}"
            req = urllib.request.Request(
                url,
                data=body,
                headers={"Content-Type": "application/json"},
                method="POST",
            )
            try:
                with urllib.request.urlopen(req, timeout=10) as resp:
                    data = json.loads(resp.read().decode("utf-8"))
                    inline = data["candidates"][0]["content"]["parts"][0]["inlineData"]
                    raw_bytes = base64.b64decode(inline["data"])
                    mime = inline.get("mimeType", "audio/wav")

                    with tempfile.NamedTemporaryFile(suffix=".wav", delete=False) as tf:
                        src_path = tf.name
                        if "pcm" in mime.lower() and not raw_bytes.startswith(b"RIFF"):
                            # Raw 24kHz 16-bit mono PCM
                            with wave.open(tf, "wb") as wf:
                                wf.setnchannels(1)
                                wf.setsampwidth(2)
                                wf.setframerate(24000)
                                wf.writeframes(raw_bytes)
                        else:
                            tf.write(raw_bytes)

                    try:
                        return normalize_to_quectel_8k_wav(src_path)
                    finally:
                        if os.path.exists(src_path):
                            os.remove(src_path)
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
                ["say", "-v", mac_voice, "-r", "178", "-o", aiff_path, text],
                check=True,
                stdout=subprocess.DEVNULL,
                stderr=subprocess.DEVNULL,
            )
            return normalize_to_quectel_8k_wav(aiff_path)
        finally:
            if os.path.exists(aiff_path):
                os.remove(aiff_path)
