import asyncio
import base64
from datetime import datetime, timedelta, timezone
import io
import json
import threading
import time
import wave
from typing import Dict, List, Optional, Tuple

import numpy as np
import websockets

from tts_engine import fast_bytes_to_quectel_8k_wav


LIVE_MODEL = "gemini-2.5-flash-native-audio-preview-09-2025"

LIVE_TOOL_DECLARATIONS = [
    {
        "functionDeclarations": [
            {
                "name": "update_call_state",
                "description": (
                    "Call whenever the customer shares onboarding details, chooses preferred onboarding method "
                    "(whatsapp/on_call/website), asks for image upload, requests a callback reschedule, switches "
                    "language explicitly, or when the call should end."
                ),
                "parameters": {
                    "type": "OBJECT",
                    "properties": {
                        "preferred_onboarding_method": {"type": "STRING", "description": "whatsapp, on_call, or website"},
                        "on_call_onboarding_complete": {"type": "BOOLEAN"},
                        "request_image_update": {"type": "BOOLEAN"},
                        "owner_name": {"type": "STRING"},
                        "turf_name": {"type": "STRING"},
                        "city": {"type": "STRING"},
                        "sports": {"type": "STRING"},
                        "surface_type": {"type": "STRING"},
                        "operating_hours": {"type": "STRING"},
                        "weekday_price": {"type": "STRING"},
                        "weekend_price": {"type": "STRING"},
                        "caller_type": {"type": "STRING", "description": "turf_owner or player"},
                        "issue_category": {"type": "STRING"},
                        "booking_reference": {"type": "STRING"},
                        "needs_escalation": {"type": "BOOLEAN"},
                        "reschedule_at": {"type": "STRING", "description": "YYYY-MM-DD HH:MM:SS in 24h IST"},
                        "reschedule_reason": {"type": "STRING"},
                        "outcome": {
                            "type": "STRING",
                            "description": "ongoing, interested, completed, callback_requested, busy, network_issue, not_interested, or do_not_call",
                        },
                        "selected_language": {"type": "STRING"},
                        "explicit_language_change": {"type": "BOOLEAN"},
                        "end_call": {"type": "BOOLEAN"},
                        "summary": {"type": "STRING"},
                    },
                },
            }
        ]
    }
]


def _wav8k_to_pcm16k_bytes(wav_bytes: bytes) -> bytes:
    """Upsamples 8kHz 16-bit mono WAV to 16kHz 16-bit mono L16 PCM required by Gemini Live realtimeInput (~0.2ms)."""
    with wave.open(io.BytesIO(wav_bytes), "rb") as wf:
        rate = wf.getframerate() or 8000
        pcm = wf.readframes(wf.getnframes())
    even = len(pcm) - (len(pcm) % 2)
    s8 = np.frombuffer(pcm[:even], dtype=np.int16)
    if rate == 16000:
        return s8.tobytes()
    # Smooth 2x linear upsample (8000 Hz -> 16000 Hz)
    if s8.size < 2:
        return np.repeat(s8, 2).tobytes()
    out = np.empty(s8.size * 2, dtype=np.int16)
    out[0::2] = s8
    out[1:-1:2] = ((s8[:-1].astype(np.int32) + s8[1:].astype(np.int32)) >> 1).astype(np.int16)
    out[-1] = s8[-1]
    return out.tobytes()


class GeminiLiveCallSession:
    """
    Persistent per-call Gemini Live Speech-to-Speech WebSocket session (BidiGenerateContent)
    with thinkingBudget=0, live audio-in/audio-out, transcription, and CRM/onboarding tool calls.
    """

    def __init__(
        self,
        api_key: str,
        system_prompt: str,
        agent_name: str = "Kavya",
        voice_name: str = "Aoede",
        locked_language: str = "",
        contact_name: str = "",
        context_notes: str = "",
        workflow_type: str = "general",
    ):
        self.api_key = api_key.strip()
        self.voice_name = voice_name if voice_name in {"Aoede", "Kore", "Puck", "Charon", "Fenrir", "Zephyr"} else "Aoede"

        ist_str = datetime.now(timezone(timedelta(hours=5, minutes=30))).strftime("%Y-%m-%d %H:%M:%S (%A)")
        short_persona = agent_name.split("—")[0].split("-")[0].strip() or "Kavya"
        lang_rule = (
            f"LOCKED CUSTOMER LANGUAGE: {locked_language}. Speak ONLY in {locked_language} unless the caller explicitly requests another language."
            if locked_language and "auto-detect" not in locked_language.lower()
            else "Omnilingual across all 25 Indian languages: reply fluently in whichever language the caller speaks."
        )

        self.full_instruction = (
            f"You are {short_persona}, live phone voice assistant for turf.infoleena.com ({workflow_type}). "
            f"Current IST: {ist_str}. Customer: {contact_name or 'Caller'}.\n"
            f"{lang_rule}\n"
            f"Keep every spoken reply warm, natural, and concise (1 short sentence, 10-16 words). "
            f"Always answer the caller's direct question first. Call update_call_state whenever structured fields, "
            f"onboarding choice, callback reschedule, or end_call changes.\n"
            f"Instructions:\n{system_prompt}\n"
            f"Context:\n{(context_notes or '')[:750]}"
        )

        self._loop: Optional[asyncio.AbstractEventLoop] = None
        self._ws = None
        self._thread: Optional[threading.Thread] = None

    def connect(self, timeout: float = 5.5) -> bool:
        if not self.api_key:
            return False

        ready = threading.Event()
        ok_box = [False]

        def _runner():
            loop = asyncio.new_event_loop()
            asyncio.set_event_loop(loop)
            self._loop = loop

            async def _open():
                url = (
                    "wss://generativelanguage.googleapis.com/ws/"
                    f"google.ai.generativelanguage.v1beta.GenerativeService.BidiGenerateContent?key={self.api_key}"
                )
                self._ws = await websockets.connect(url, open_timeout=4.5, max_size=8 * 1024 * 1024)
                setup_msg = {
                    "setup": {
                        "model": f"models/{LIVE_MODEL}",
                        "generationConfig": {
                            "responseModalities": ["AUDIO"],
                            "thinkingConfig": {"thinkingBudget": 0},
                            "speechConfig": {
                                "voiceConfig": {"prebuiltVoiceConfig": {"voiceName": self.voice_name}}
                            },
                        },
                        "systemInstruction": {"parts": [{"text": self.full_instruction}]},
                        "tools": LIVE_TOOL_DECLARATIONS,
                        "inputAudioTranscription": {},
                        "outputAudioTranscription": {},
                    }
                }
                await self._ws.send(json.dumps(setup_msg))
                await asyncio.wait_for(self._ws.recv(), timeout=4.5)
                ok_box[0] = True

            try:
                loop.run_until_complete(_open())
            except Exception as e:
                print(f"[Gemini Live] Setup warning: {e}", flush=True)
            finally:
                ready.set()

            if ok_box[0]:
                loop.run_forever()

        self._thread = threading.Thread(target=_runner, daemon=True, name="GeminiLiveWS")
        self._thread.start()
        ready.wait(timeout=timeout)
        return ok_box[0]

    def send_audio_turn(self, caller_wav_8k: bytes, timeout: float = 9.0) -> Tuple[bytes, float, Dict]:
        """Streams caller 8kHz WAV (upsampled to 16kHz PCM) over the open Live WS and returns (reply_8k_wav, dur, meta)."""
        if not self._loop or not self._ws:
            raise RuntimeError("Gemini Live WS not connected")

        pcm16 = _wav8k_to_pcm16k_bytes(caller_wav_8k)

        async def _turn() -> Tuple[bytes, float, Dict]:
            t0 = time.perf_counter()
            # Stream 40ms (1280-byte) 16kHz PCM frames + end-of-activity marker
            for i in range(0, len(pcm16), 3200):
                chunk_b64 = base64.b64encode(pcm16[i : i + 3200]).decode("ascii")
                await self._ws.send(
                    json.dumps(
                        {
                            "realtimeInput": {
                                "mediaChunks": [{"mimeType": "audio/pcm;rate=16000", "data": chunk_b64}]
                            }
                        }
                    )
                )
            await self._ws.send(json.dumps({"realtimeInput": {"audioStreamEnd": True}}))

            out_pcm24 = bytearray()
            in_tx: List[str] = []
            out_tx: List[str] = []
            meta: Dict = {"extracted_data": {}}

            while True:
                raw = await asyncio.wait_for(self._ws.recv(), timeout=timeout)
                msg = json.loads(raw)

                if "toolCall" in msg:
                    resps = []
                    for fc in msg["toolCall"].get("functionCalls", []):
                        args = fc.get("args") or {}
                        for k in ("outcome", "selected_language", "explicit_language_change", "end_call", "summary"):
                            if k in args:
                                meta[k] = args.pop(k)
                        meta["extracted_data"].update({k: v for k, v in args.items() if v not in (None, "")})
                        resps.append({"id": fc.get("id"), "name": fc.get("name"), "response": {"ok": True}})
                    if resps:
                        await self._ws.send(json.dumps({"toolResponse": {"functionResponses": resps}}))
                    continue

                sc = msg.get("serverContent") or {}
                if sc.get("inputTranscription", {}).get("text"):
                    in_tx.append(sc["inputTranscription"]["text"])
                if sc.get("outputTranscription", {}).get("text"):
                    out_tx.append(sc["outputTranscription"]["text"])

                for part in sc.get("modelTurn", {}).get("parts", []):
                    inl = part.get("inlineData")
                    if inl and inl.get("data"):
                        out_pcm24.extend(base64.b64decode(inl["data"]))

                if sc.get("turnComplete"):
                    break

            wav8, dur8 = fast_bytes_to_quectel_8k_wav(bytes(out_pcm24), "audio/l16;rate=24000")
            meta["caller_transcript"] = "".join(in_tx).strip()
            meta["agent_reply"] = "".join(out_tx).strip()
            meta["latency_ms"] = int((time.perf_counter() - t0) * 1000)
            return wav8, dur8, meta

        return asyncio.run_coroutine_threadsafe(_turn(), self._loop).result(timeout=timeout + 1.5)

    def close(self):
        if self._loop and self._ws:
            async def _cls():
                try:
                    await self._ws.close()
                except Exception:
                    pass

            try:
                asyncio.run_coroutine_threadsafe(_cls(), self._loop).result(timeout=1.5)
            except Exception:
                pass
            self._loop.call_soon_threadsafe(self._loop.stop)
        self._ws = None
