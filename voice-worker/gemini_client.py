import base64
from datetime import datetime, timedelta, timezone
import json
import re
import time
from typing import Callable, Dict, List, Optional, Tuple

import httpx


FALLBACK_MODELS = [
    "gemini-3.1-flash-lite",
    "gemini-flash-lite-latest",
    "gemini-3.5-flash-lite",
]

# Persistent IPv4 thread-safe keep-alive pool to Google Generative Language API (eliminates IPv6 Happy Eyeballs spikes!)
_GEMINI_HTTP = httpx.Client(
    http2=False,
    timeout=httpx.Timeout(12.0, connect=3.5),
    headers={"Content-Type": "application/json"},
    transport=httpx.HTTPTransport(
        local_address="0.0.0.0",
        limits=httpx.Limits(max_connections=12, max_keepalive_connections=12),
    ),
)
_GREETING_TRANSLATION_CACHE: Dict[Tuple[str, str], str] = {}

_EARLY_LANG_RE = re.compile(r'"selected_language"\s*:\s*"((?:[^"\\]|\\.)*)"')
_EARLY_REPLY_RE = re.compile(r'"agent_reply"\s*:\s*"((?:[^"\\]|\\.)*)"')


def warm_gemini_connection(api_key: str, model: str = "gemini-3.1-flash-lite"):
    """Pre-warms the TLS keep-alive socket to generativelanguage.googleapis.com on worker startup."""
    if not api_key:
        return
    try:
        _GEMINI_HTTP.post(
            f"https://generativelanguage.googleapis.com/v1beta/models/{model}:generateContent?key={api_key}",
            json={
                "contents": [{"parts": [{"text": '{"ok":true}'}]}],
                "generationConfig": {"responseMimeType": "application/json", "maxOutputTokens": 12},
            },
        )
    except Exception:
        pass


class GeminiVoiceBrain:
    """
    Ultra-low-latency Multimodal Gemini Voice Brain supporting all 25 Indian languages
    with sticky language lock + SSE early-'agent_reply' extraction so TTS runs in parallel!
    """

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
            f"Adapt this phone greeting naturally into {target_language} using its native Unicode script "
            f"(or Roman Hinglish if Hinglish). Do NOT list multiple languages to choose from — greet directly "
            f"and concisely in {target_language} in 1 short warm sentence (max 18 words). "
            f"Output ONLY the spoken greeting:\n\n{greeting_text}"
        )
        payload = {
            "contents": [{"parts": [{"text": prompt}]}],
            "generationConfig": {"temperature": 0.25, "maxOutputTokens": 90},
        }

        for model in self.models:
            url = f"https://generativelanguage.googleapis.com/v1beta/models/{model}:generateContent?key={self.api_key}"
            try:
                resp = _GEMINI_HTTP.post(url, json=payload)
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
        audio_bytes: bytes,
        system_prompt: str,
        language: str,
        history: List[Dict[str, str]],
        contact_name: Optional[str] = None,
        context_notes: Optional[str] = None,
        workflow_type: str = "general",
        is_last_turn: bool = False,
        locked_language: Optional[str] = None,
        audio_mime: str = "audio/mp3",
        on_early_reply: Optional[Callable[[str, str], None]] = None,
    ) -> Dict:
        if not self.api_key:
            raise RuntimeError("GEMINI_API_KEY is missing.")

        history_lines = [
            f"{'Agent' if m['role'] == 'agent' else 'Caller'}: {m['content']}"
            for m in history[-6:]
        ]
        transcript_so_far = "\n".join(history_lines) if history_lines else "(Call just started)"

        contact_ctx = ""
        if contact_name:
            contact_ctx += f"\nCustomer Name: {contact_name}"
        if context_notes:
            contact_ctx += f"\nContext: {context_notes[:750]}"

        active_lock = (locked_language or "").strip()
        if active_lock and "auto-detect" in active_lock.lower():
            active_lock = ""

        if active_lock:
            lang_directive = (
                f"LOCKED CUSTOMER LANGUAGE: {active_lock}. "
                f"CRITICAL RULE: The customer already selected {active_lock}. Speak ONLY in {active_lock} "
                f"(using its natural spoken phrasing and native Unicode script), EVEN IF the caller uses short English "
                f"words like 'Okay', 'Yes', 'On-call', 'WhatsApp', or 'Call me later'. "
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
                "LANGUAGE using its native Unicode script (or Roman Hinglish), and set selected_language to that language "
                "so we lock it permanently for this and all future calls! " + fallback_note
            )

        closing_hint = (
            "\nFINAL TURN: Wrap up warmly in 1 short sentence, set end_call=true."
            if is_last_turn
            else ""
        )

        ist_now = datetime.now(timezone(timedelta(hours=5, minutes=30)))
        ist_str = ist_now.strftime("%Y-%m-%d %H:%M:%S (%A)")

        # Notice Key #1 is "selected_language" and Key #2 is "agent_reply" so SSE streams the spoken reply FIRST (~800ms)!
        instruction = f"""Real-time Indian Phone Voice Agent for turf.infoleena.com ({workflow_type}). Now IST: {ist_str}
Instructions:
{system_prompt}

Language Rule:
{lang_directive}{contact_ctx}

Transcript:
{transcript_so_far}{closing_hint}

SPEED, NATIVE SCRIPT & CONVERSATION INTELLIGENCE RULES:
- Output keys IN THIS EXACT ORDER: "selected_language" FIRST, "agent_reply" SECOND, then the remaining keys!
- STRICT SCRIPT RULE: Write "agent_reply" in the NATIVE Unicode script of the spoken language (e.g. देवनागरी for Marathi/Hindi, தமிழ் for Tamil, ગુજરાતી for Gujarati, తెలుగు for Telugu, ಕನ್ನಡ for Kannada, മലയാളം for Malayalam, বাংলা for Bengali, ਪੰਜਾਬੀ for Punjabi) — NEVER Roman transliteration unless Hinglish or English!
- Keep "agent_reply" to ONE natural, warm spoken sentence (10 to 16 words max, no markdown/emojis).
- NEVER REPEAT THE SAME QUESTION TWICE IN A ROW! Listen carefully to what the caller actually just said:
  * If they say "कॉल कट करा" / "नको" / "disconnect" / "not interested", warmly say goodbye as a statement (NO question!) and set end_call=true, outcome="not_interested".
  * If they say "नंतर बोलू" / "१५ मिनिटांनी कॉल करा" / "call me later in X minutes", confirm the callback warmly as a STATEMENT (NEVER ask a question when setting end_call=true!), set end_call=true, outcome="callback_requested", and compute extracted_data.reschedule_at ("YYYY-MM-DD HH:MM:SS" IST). If they asked to talk later WITHOUT specifying when, ask their preferred time and keep end_call=false so they can answer!
- Keep "extracted_data" SPARSE: ONLY include keys newly mentioned in THIS turn (omit all empty/false keys! Allowed when mentioned: preferred_onboarding_method ["whatsapp"|"on_call"|"website"], on_call_onboarding_complete [true], request_image_update [true], owner_name, turf_name, city, sports, surface_type, operating_hours, weekday_price, weekend_price, send_whatsapp_invite [true], caller_type ["player"|"turf_owner"], issue_category, booking_reference, needs_escalation [true], reschedule_at ["YYYY-MM-DD HH:MM:SS" 24h IST], reschedule_reason).

Return STRICT JSON with keys in this exact order:
{{"selected_language": "...", "agent_reply": "...", "caller_transcript": "...", "explicit_language_change": false, "end_call": false, "outcome": "ongoing|interested|completed|callback_requested|busy|network_issue|not_interested|do_not_call", "summary": "...", "extracted_data": {{}}}}"""

        audio_b64 = base64.b64encode(audio_bytes).decode("ascii")
        payload = {
            "contents": [
                {
                    "role": "user",
                    "parts": [
                        {"text": instruction},
                        {"inlineData": {"mimeType": audio_mime, "data": audio_b64}},
                    ],
                }
            ],
            "generationConfig": {
                "responseMimeType": "application/json",
                "temperature": 0.3,
                "maxOutputTokens": 240,
            },
        }

        last_err = None
        for model in self.models:
            url = f"https://generativelanguage.googleapis.com/v1beta/models/{model}:streamGenerateContent?alt=sse&key={self.api_key}"
            t0 = time.time()
            early_fired = False
            raw_acc = ""
            try:
                with _GEMINI_HTTP.stream("POST", url, json=payload) as resp:
                    if resp.status_code != 200:
                        last_err = f"{model} HTTP {resp.status_code}"
                        continue

                    for line in resp.iter_lines():
                        if not line or not line.startswith("data:"):
                            continue
                        chunk_obj = json.loads(line[5:].strip())
                        for part in chunk_obj.get("candidates", [{}])[0].get("content", {}).get("parts", []):
                            txt = part.get("text")
                            if txt:
                                raw_acc += txt

                        # Fire TTS in parallel the instant "agent_reply": "..." closes (~400ms before full JSON finishes!)
                        if not early_fired and on_early_reply is not None:
                            m_rep = _EARLY_REPLY_RE.search(raw_acc)
                            if m_rep:
                                try:
                                    early_reply = json.loads(f'"{m_rep.group(1)}"').strip()
                                    m_lang = _EARLY_LANG_RE.search(raw_acc)
                                    early_lang = (
                                        json.loads(f'"{m_lang.group(1)}"').strip()
                                        if m_lang
                                        else (active_lock or language)
                                    )
                                    if early_reply:
                                        early_fired = True
                                        on_early_reply(early_reply, early_lang)
                                except Exception:
                                    pass

                parsed = json.loads(raw_acc.strip() or "{}")
                if isinstance(parsed, dict) and parsed:
                    parsed["latency_ms"] = int((time.time() - t0) * 1000)
                    parsed["model_used"] = model
                    if active_lock and not parsed.get("explicit_language_change"):
                        parsed["selected_language"] = active_lock
                    return parsed
            except Exception as e:
                last_err = f"{model}: {e}"
                continue

        raise RuntimeError(f"All Gemini voice models failed. Last error: {last_err}")
