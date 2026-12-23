import base64
import json
import time
import urllib.error
import urllib.request
from typing import Dict, List, Optional


FALLBACK_MODELS = [
    "gemini-3.1-flash-lite",
    "gemini-3.5-flash-lite",
    "gemini-flash-lite-latest",
    "gemini-3.8-flash",
]


class GeminiVoiceBrain:
    """Multimodal Gemini client that processes caller 8kHz WAV audio directly into structured replies."""

    def __init__(self, api_key: str, preferred_model: str = "gemini-3.1-flash-lite"):
        self.api_key = api_key.strip()
        models = [preferred_model.strip()] if preferred_model else []
        for m in FALLBACK_MODELS:
            if m not in models:
                models.append(m)
        self.models = models

    def process_caller_audio(
        self,
        wav_bytes: bytes,
        system_prompt: str,
        language: str,
        history: List[Dict[str, str]],
        contact_name: Optional[str] = None,
        context_notes: Optional[str] = None,
        is_last_turn: bool = False,
    ) -> Dict:
        if not self.api_key:
            raise RuntimeError("GEMINI_API_KEY is missing.")

        history_lines = []
        for msg in history[-10:]:
            speaker = "Agent" if msg["role"] == "agent" else "Caller"
            history_lines.append(f"{speaker}: {msg['content']}")
        transcript_so_far = "\n".join(history_lines) if history_lines else "(Call just started)"

        contact_ctx = ""
        if contact_name:
            contact_ctx += f"\nCaller/Customer Name: {contact_name}"
        if context_notes:
            contact_ctx += f"\nCustomer Context/Notes: {context_notes}"

        closing_hint = (
            "\nIMPORTANT: This is the final turn of the call. Politely wrap up, set end_call=true, and provide summary."
            if is_last_turn
            else ""
        )

        instruction = f"""You are a real-time AI Phone Calling Agent on a live voice call.
Agent System Instructions:
{system_prompt}

Preferred Language Style: {language} (match the caller naturally if they speak Hindi, Hinglish, Marathi, or English).{contact_ctx}

Conversation So Far:
{transcript_so_far}
{closing_hint}

Listen carefully to the attached audio recording from the caller and respond strictly as JSON with these exact keys:
- "caller_transcript": Exact transcription of what the caller said (empty string "" ONLY if there is pure silence/background noise and no speech).
- "agent_reply": Your next spoken response for the phone call. Keep it natural, warm, conversational, and concise (1 to 2 short sentences, no markdown, no emojis, no bullet points, easy to speak aloud).
- "end_call": boolean (true ONLY if the caller says goodbye/hangs up, the goal of the call is fully completed, or this is the final turn).
- "outcome": one of "ongoing", "interested", "completed", "callback_requested", "not_interested", "unanswered".
- "summary": 1-2 sentence summary of the call outcome so far.
"""

        b64_wav = base64.b64encode(wav_bytes).decode("ascii")
        payload = {
            "contents": [
                {
                    "role": "user",
                    "parts": [
                        {"text": instruction},
                        {"inlineData": {"mimeType": "audio/wav", "data": b64_wav}},
                    ],
                }
            ],
            "generationConfig": {
                "responseMimeType": "application/json",
                "temperature": 0.5,
            },
        }
        body_bytes = json.dumps(payload).encode("utf-8")

        last_err = None
        for model in self.models:
            t0 = time.time()
            url = f"https://generativelanguage.googleapis.com/v1beta/models/{model}:generateContent?key={self.api_key}"
            req = urllib.request.Request(
                url,
                data=body_bytes,
                headers={"Content-Type": "application/json"},
                method="POST",
            )
            try:
                with urllib.request.urlopen(req, timeout=14) as resp:
                    resp_json = json.loads(resp.read().decode("utf-8"))
                    raw_text = (
                        resp_json["candidates"][0]["content"]["parts"][0]["text"].strip()
                    )
                    parsed = json.loads(raw_text)
                    parsed["latency_ms"] = int((time.time() - t0) * 1000)
                    parsed["model_used"] = model
                    return parsed
            except Exception as e:
                last_err = f"{model}: {e}"
                continue

        raise RuntimeError(f"All Gemini models failed. Last error: {last_err}")
