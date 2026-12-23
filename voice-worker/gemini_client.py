import base64
from datetime import datetime, timedelta, timezone
import json
import time
import urllib.request
from typing import Dict, List, Optional


FALLBACK_MODELS = [
    "gemini-3.1-flash-lite",
    "gemini-3.5-flash-lite",
    "gemini-flash-lite-latest",
    "gemini-3.8-flash",
]


class GeminiVoiceBrain:
    """Multimodal Gemini client supporting all 22 Indian Scheduled Languages + Hinglish + Indian English."""

    def __init__(self, api_key: str, preferred_model: str = "gemini-3.1-flash-lite"):
        self.api_key = api_key.strip()
        models = [preferred_model.strip()] if preferred_model else []
        for m in FALLBACK_MODELS:
            if m not in models:
                models.append(m)
        self.models = models

    def localize_greeting(self, greeting_text: str, target_language: str, base_language: str = "") -> str:
        """Dynamically adapts an opening greeting into the requested Indian language before dialing."""
        if (
            not self.api_key
            or not target_language
            or target_language == base_language
            or "auto-detect" in target_language.lower()
        ):
            return greeting_text

        prompt = (
            f"Adapt and translate this phone call greeting naturally into {target_language}. "
            f"Write it in the natural conversational spoken style and native script of {target_language} "
            f"(or Roman Hinglish if Hinglish is requested) so neural Text-to-Speech pronounces it authentically. "
            f"Output ONLY the spoken greeting text without quotes or commentary:\n\n{greeting_text}"
        )
        payload = json.dumps(
            {
                "contents": [{"parts": [{"text": prompt}]}],
                "generationConfig": {"temperature": 0.3},
            }
        ).encode("utf-8")

        for model in self.models:
            url = f"https://generativelanguage.googleapis.com/v1beta/models/{model}:generateContent?key={self.api_key}"
            req = urllib.request.Request(url, data=payload, headers={"Content-Type": "application/json"}, method="POST")
            try:
                with urllib.request.urlopen(req, timeout=8) as resp:
                    data = json.loads(resp.read().decode("utf-8"))
                    out = data["candidates"][0]["content"]["parts"][0]["text"].strip().strip("\"'")
                    if out:
                        return out
            except Exception:
                continue

        return greeting_text

    def process_caller_audio(
        self,
        wav_bytes: bytes,
        system_prompt: str,
        language: str,
        history: List[Dict[str, str]],
        contact_name: Optional[str] = None,
        context_notes: Optional[str] = None,
        workflow_type: str = "general",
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

        is_auto = "auto-detect" in (language or "").lower()
        fallback_note = (
            'If the caller only says a neutral greeting like "Hello", respond in warm Hinglish / Indian English until they speak a specific language.'
            if is_auto
            else f'Only if the caller utterance is neutral/ambiguous (like "Hello"), use {language} as the default.'
        )
        lang_directive = (
            "EVERY AGENT IS 100% OMNILINGUAL ACROSS ALL INDIAN LANGUAGES "
            "(Hindi, Hinglish, Indian English, Marathi, Gujarati, Bengali, Tamil, Telugu, Kannada, Malayalam, "
            "Punjabi, Odia, Assamese, Urdu, Konkani, Nepali, Maithili, Sindhi, Kashmiri, Dogri, Manipuri/Meitei, "
            "Bodo, Santali, and Sanskrit). "
            "CRITICAL RULE: Always detect whichever language the caller actually spoke (or asked you to speak) in this audio turn "
            "and reply fluently in THAT EXACT SAME LANGUAGE using its natural spoken phrasing and native script "
            "(or Roman Hinglish when mixing Hindi+English) so neural TTS pronounces every syllable authentically — "
            "switching languages immediately mid-call whenever the caller switches! "
            + fallback_note
        )

        closing_hint = (
            "\nIMPORTANT: This is the final turn of the call. Politely wrap up in the caller's language, set end_call=true, and provide summary."
            if is_last_turn
            else ""
        )

        ist_now = datetime.now(timezone(timedelta(hours=5, minutes=30)))
        ist_str = ist_now.strftime("%Y-%m-%d %H:%M:%S (%A)")

        reschedule_fields = (
            '"reschedule_at" (strict "YYYY-MM-DD HH:MM:SS" 24-hour IST timestamp ONLY if caller asks to reschedule/call back later, else ""), '
            '"reschedule_reason" (short reason/purpose if caller asked to reschedule, else "")'
        )

        if workflow_type == "onboarding":
            extract_spec = (
                '- "extracted_data": JSON object extracting any mentioned fields among '
                '{"owner_name", "turf_name", "city", "sports", "surface_type", "operating_hours", '
                '"weekday_price", "weekend_price", "send_whatsapp_invite" (boolean — true when ready for WhatsApp bot), '
                + reschedule_fields + " }."
            )
        elif workflow_type == "marketing":
            extract_spec = (
                '- "extracted_data": JSON object extracting any mentioned fields among '
                '{"owner_name", "turf_name", "city", "court_count", "current_booking_method", '
                '"callback_time", "send_whatsapp_invite" (boolean — true if owner wants WhatsApp trial link), '
                + reschedule_fields + " }."
            )
        elif workflow_type == "resolution":
            extract_spec = (
                '- "extracted_data": JSON object extracting {"caller_type" ("player" or "turf_owner"), '
                '"issue_category" ("booking", "payment_refund", "cancellation", "payout_wallet", "slot_lock", "onboarding_help", "other"), '
                '"booking_reference", "resolution_provided", "needs_escalation" (boolean), "send_whatsapp_invite" (boolean), '
                + reschedule_fields + " }."
            )
        else:
            extract_spec = (
                '- "extracted_data": JSON object extracting {' + reschedule_fields + '} plus any other structured details mentioned by the caller.'
            )

        instruction = f"""You are a real-time AI Phone Calling Agent in India on a live voice call for turf.infoleena.com & crm.infoleena.com (Workflow: {workflow_type}).
Current Date & Time (IST, Asia/Kolkata): {ist_str}

Agent System Instructions:
{system_prompt}

Language Directive ({language}):
{lang_directive}{contact_ctx}

CALL RESCHEDULING RULE:
If the caller says they are busy, driving, in a meeting, or asks you to call back later / after X minutes/hours / tomorrow / at a specific time (in ANY Indian language):
1. Politely confirm the rescheduled callback time aloud in their language.
2. Set "outcome": "callback_requested" and "end_call": true.
3. Compute the exact callback timestamp relative to Current Date & Time (IST) and return it in extracted_data.reschedule_at as "YYYY-MM-DD HH:MM:SS" (24-hour IST) along with extracted_data.reschedule_reason.

Conversation So Far:
{transcript_so_far}
{closing_hint}

Listen carefully to the attached audio recording from the caller and respond strictly as JSON with these exact keys:
- "caller_transcript": Exact transcription of what the caller said in their spoken language (empty string "" ONLY if there is pure silence/background noise and no speech).
- "agent_reply": Your next spoken response for the phone call in the target/detected Indian language. Keep it natural, warm, conversational, and concise (1 to 2 short sentences, no markdown, no emojis, no bullet points, easy to speak aloud).
- "detected_language": The Indian language detected in the caller's audio.
- "end_call": boolean (true ONLY if the caller says goodbye/hangs up, the goal of the call is fully completed, or this is the final turn).
- "outcome": one of "ongoing", "interested", "completed", "callback_requested", "not_interested", "unanswered".
- "summary": 1-2 sentence English summary of the call outcome so far.
{extract_spec}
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
