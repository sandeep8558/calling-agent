import base64
from datetime import datetime, timedelta, timezone
import json
import time
from typing import Dict, List, Optional, Tuple

import requests


FALLBACK_MODELS = [
    "gemini-3.1-flash-lite",
    "gemini-flash-lite-latest",
    "gemini-3.5-flash-lite",
]

# Persistent keep-alive HTTP session across the entire voice worker process (0ms TLS handshake on turns!)
_GEMINI_SESSION = requests.Session()
_GEMINI_SESSION.headers.update({"Content-Type": "application/json"})
_GREETING_TRANSLATION_CACHE: Dict[Tuple[str, str], str] = {}


class GeminiVoiceBrain:
    """Ultra-low-latency Multimodal Gemini Voice Brain supporting all 25 Indian languages with sticky language lock."""

    def __init__(self, api_key: str, preferred_model: str = "gemini-3.1-flash-lite"):
        self.api_key = api_key.strip()
        models = [preferred_model.strip()] if preferred_model else []
        for m in FALLBACK_MODELS:
            if m not in models:
                models.append(m)
        self.models = models

    def localize_greeting(self, greeting_text: str, target_language: str, base_language: str = "") -> str:
        """Adapts an opening greeting into the customer's remembered Indian language (cached in RAM for 0ms repeat calls)."""
        if (
            not self.api_key
            or not target_language
            or target_language == base_language
            or "auto-detect" in target_language.lower()
        ):
            return greeting_text

        cache_key = (target_language.strip(), greeting_text.strip())
        if cache_key in _GREETING_TRANSLATION_CACHE:
            return _GREETING_TRANSLATION_CACHE[cache_key]

        prompt = (
            f"Adapt this phone greeting naturally into {target_language} using its native script "
            f"(or Roman Hinglish if Hinglish). Do NOT list multiple languages to choose from — greet directly "
            f"and concisely in {target_language} in 1 short warm sentence (max 20 words). "
            f"Output ONLY the spoken greeting:\n\n{greeting_text}"
        )
        payload = {
            "contents": [{"parts": [{"text": prompt}]}],
            "generationConfig": {"temperature": 0.25},
        }

        for model in self.models:
            url = f"https://generativelanguage.googleapis.com/v1beta/models/{model}:generateContent?key={self.api_key}"
            try:
                resp = _GEMINI_SESSION.post(url, json=payload, timeout=7)
                if resp.status_code == 200:
                    data = resp.json()
                    out = data["candidates"][0]["content"]["parts"][0]["text"].strip().strip("\"'")
                    if out:
                        _GREETING_TRANSLATION_CACHE[cache_key] = out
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
        locked_language: Optional[str] = None,
    ) -> Dict:
        if not self.api_key:
            raise RuntimeError("GEMINI_API_KEY is missing.")

        history_lines = [
            f"{'Agent' if m['role'] == 'agent' else 'Caller'}: {m['content']}"
            for m in history[-8:]
        ]
        transcript_so_far = "\n".join(history_lines) if history_lines else "(Call just started)"

        contact_ctx = ""
        if contact_name:
            contact_ctx += f"\nCustomer Name: {contact_name}"
        if context_notes:
            contact_ctx += f"\nContext: {context_notes[:900]}"

        active_lock = (locked_language or "").strip()
        if active_lock and "auto-detect" in active_lock.lower():
            active_lock = ""

        if active_lock:
            lang_directive = (
                f"LOCKED CUSTOMER LANGUAGE: {active_lock}. "
                f"CRITICAL RULE: The customer already selected {active_lock}. You MUST speak ONLY in {active_lock} "
                f"(using its natural spoken phrasing and native script so neural TTS pronounces it cleanly), "
                f"EVEN IF the caller uses short English words like 'Okay', 'Yes', 'On-call', 'WhatsApp', or 'Call me later'. "
                f"ONLY switch away from {active_lock} if the caller EXPLICITLY asks to change languages "
                f"(e.g., 'Talk in Hindi', 'Speak Tamil', 'Marathi madhe bola'), in which case set "
                f'explicit_language_change=true and selected_language to the new language; otherwise set '
                f'explicit_language_change=false and selected_language="{active_lock}".'
            )
        else:
            is_auto = "auto-detect" in (language or "").lower()
            fallback_note = (
                "If the caller only says 'Hello', reply in warm Hinglish / Indian English."
                if is_auto
                else f"If neutral ('Hello'), default to {language}."
            )
            lang_directive = (
                "Detect whichever Indian language the caller spoke or requested (Hindi, Hinglish, English, Marathi, "
                "Gujarati, Bengali, Tamil, Telugu, Kannada, Malayalam, Punjabi, Odia, Assamese, Urdu, Konkani, Nepali, "
                "Maithili, Sindhi, Kashmiri, Dogri, Manipuri, Bodo, Santali, Sanskrit), reply fluently in THAT EXACT "
                "LANGUAGE using its native script (or Roman Hinglish), and set selected_language to that language "
                "so we lock it permanently for this and all future calls! " + fallback_note
            )

        closing_hint = (
            "\nFINAL TURN: Wrap up warmly in 1 short sentence, set end_call=true."
            if is_last_turn
            else ""
        )

        ist_now = datetime.now(timezone(timedelta(hours=5, minutes=30)))
        ist_str = ist_now.strftime("%Y-%m-%d %H:%M:%S (%A)")

        instruction = f"""Real-time Indian Phone Voice Agent for turf.infoleena.com ({workflow_type}). Now IST: {ist_str}
Instructions:
{system_prompt}

Language Rule:
{lang_directive}{contact_ctx}

Transcript:
{transcript_so_far}{closing_hint}

SPEED, NATIVE SCRIPT & CONCISENESS RULE:
- STRICT SCRIPT RULE: Write "agent_reply" in the NATIVE Unicode script of the spoken language (e.g. தமிழ் for Tamil, देवनागरी for Marathi/Hindi, ગુજરાતી for Gujarati, తెలుగు for Telugu, ಕನ್ನಡ for Kannada, മലയാളം for Malayalam, বাংলা for Bengali, ਪੰਜਾਬੀ for Punjabi) — NEVER use Roman transliteration unless the language is specifically Hinglish or English!
- Keep "agent_reply" to ONE short, natural spoken sentence (10 to 18 words max, ask only 1 question, no markdown/emojis) so voice synthesis plays instantly with zero awkward pause!
- Keep "extracted_data" SPARSE: ONLY include keys newly mentioned or updated in THIS turn (omit all empty/false keys!). Possible keys when mentioned: preferred_onboarding_method ("whatsapp"|"on_call"|"website"), on_call_onboarding_complete (true), request_image_update (true), owner_name, turf_name, city, sports, surface_type, operating_hours, weekday_price, weekend_price, send_whatsapp_invite (true), caller_type ("player"|"turf_owner"), issue_category, booking_reference, needs_escalation (true), reschedule_at ("YYYY-MM-DD HH:MM:SS" 24h IST), reschedule_reason.

Return STRICT JSON:
{{"caller_transcript": "...", "agent_reply": "...", "selected_language": "...", "explicit_language_change": false, "end_call": false, "outcome": "ongoing|interested|completed|callback_requested|busy|network_issue|not_interested|do_not_call", "summary": "...", "extracted_data": {{}}}}"""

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
                "temperature": 0.35,
                "maxOutputTokens": 260,
            },
        }

        last_err = None
        for model in self.models:
            t0 = time.time()
            url = f"https://generativelanguage.googleapis.com/v1beta/models/{model}:generateContent?key={self.api_key}"
            try:
                resp = _GEMINI_SESSION.post(url, json=payload, timeout=11)
                if resp.status_code == 200:
                    resp_json = resp.json()
                    raw_text = resp_json["candidates"][0]["content"]["parts"][0]["text"].strip()
                    parsed = json.loads(raw_text)
                    parsed["latency_ms"] = int((time.time() - t0) * 1000)
                    parsed["model_used"] = model
                    if "detected_language" not in parsed and "selected_language" in parsed:
                        parsed["detected_language"] = parsed["selected_language"]
                    return parsed
                last_err = f"{model}: HTTP {resp.status_code}"
            except Exception as e:
                last_err = f"{model}: {e}"
                continue

        raise RuntimeError(f"All Gemini models failed. Last error: {last_err}")
