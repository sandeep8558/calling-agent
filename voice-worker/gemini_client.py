import base64
from concurrent.futures import FIRST_COMPLETED, ThreadPoolExecutor, wait
from datetime import datetime, timedelta, timezone
import json
import re
import threading
import time
from typing import Callable, Dict, List, Optional, Tuple

import httpx


FALLBACK_MODELS = [
    "gemini-3.1-flash-lite",
    "gemini-flash-lite-latest",
    "gemini-3.5-flash-lite",
]

# Models that accept thinkingConfig={"thinkingBudget": 0} (~938ms first token, zero thinking stalls!)
_ZERO_THINK_MODELS = {"gemini-3.1-flash-lite", "gemini-3.1-flash-lite-preview", "gemini-3.5-flash-lite"}
_HEDGE_POOL = ThreadPoolExecutor(max_workers=4)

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

# Instant 0ms gender-accurate native greetings for remembered callers (zero LLM wait before answering inbound calls!)
_INSTANT_HELPLINE_GREETINGS: Dict[str, str] = {
    "marathi": "नमस्कार! माझे नाव काव्या आहे. टर्फ डॉट इन्फोलीना डॉट कॉम हेल्पलाईनवर आपले स्वागत आहे. आज मी आपली कशी मदत करू शकते?",
    "hindi": "नमस्ते! मेरा नाम काव्या है। टर्फ डॉट इन्फोलीना डॉट कॉम हेल्पलाइन में आपका स्वागत है। आज मैं आपकी क्या सहायता कर सकती हूँ?",
    "tamil": "வணக்கம்! என் பெயர் காவியா. turf dot infoleena dot com உதவி மையத்திற்கு வரவேற்கிறோம். இன்று உங்களுக்கு நான் எப்படி உதவலாம்?",
    "gujarati": "નમસ્તે! મારું નામ કાવ્યા છે. turf dot infoleena dot com હેલ્પલાઇનમાં આપનું સ્વાગત છે. આજે હું આપની શું મદદ કરી શકું?",
    "telugu": "నమస్కారం! నా పేరు కావ్య. turf dot infoleena dot com హెల్ప్‌లైన్‌కు స్వాగతం. ఈరోజు నేను మీకు ఎలా సహాయం చేయగలను?",
    "kannada": "ನಮಸ್ಕಾರ! ನನ್ನ ಹೆಸರು ಕಾವ್ಯ. turf dot infoleena dot com ಸಹಾಯವಾಣಿಗೆ ಸ್ವಾಗತ. ಇಂದು ನಾನು ನಿಮಗೆ ಹೇಗೆ ಸಹಾಯ ಮಾಡಲಿ?",
    "malayalam": "നമസ്കാരം! എന്റെ പേര് കാവ്യ. turf dot infoleena dot com ഹെൽപ്പ്‌ലൈനിലേക്ക് സ്വാഗതം. ഇന്ന് ഞാൻ നിങ്ങളെ എങ്ങനെ സഹായിക്കണം?",
    "bengali": "নমস্কার! আমার নাম কাব্য। turf dot infoleena dot com হেল্পলাইনে আপনাকে স্বাগতম। আজ আমি আপনাকে কীভাবে সাহায্য করতে পারি?",
    "punjabi": "ਸਤਿ ਸ੍ਰੀ ਅਕਾਲ! ਮੇਰਾ ਨਾਮ ਕਾਵਿਆ ਹੈ। turf dot infoleena dot com ਹੈਲਪਲਾਈਨ ਵਿੱਚ ਤੁਹਾਡਾ ਸੁਆਗਤ ਹੈ। ਅੱਜ ਮੈਂ ਤੁਹਾਡੀ ਕੀ ਮਦਦ ਕਰ ਸਕਦੀ ਹਾਂ?",
    "urdu": "آداب! میرا نام کاویا ہے۔ turf dot infoleena dot com ہیلپ لائن میں خوش آمدید۔ آج میں آپ کی کیا مدد کر سکتی ہوں؟",
    "nepali": "नमस्ते! मेरो नाम काव्या हो। टर्फ डट इन्फोलिना डट कम हेल्पलाइनमा स्वागत छ। आज म तपाईंलाई कसरी सहयोग गर्न सक्छु?",
    "english": "Hello! My name is Kavya, welcome to turf dot infoleena dot com official helpline. How can I help you today?",
}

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
        """Adapts an opening greeting into the customer's remembered Indian language (0ms instant lookup for helpline!)."""
        if (
            not target_language
            or target_language == base_language
            or "auto-detect" in target_language.lower()
        ):
            return greeting_text

        low_lang = target_language.lower()
        if "helpline" in greeting_text.lower() or "how can i help" in greeting_text.lower():
            for key, native_greet in _INSTANT_HELPLINE_GREETINGS.items():
                if key in low_lang:
                    return native_greet

        if not self.api_key:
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
        audio_mime: str = "audio/wav",
        on_early_reply: Optional[Callable[[str, str], None]] = None,
        agent_name: str = "Kavya",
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
        short_persona = (agent_name.split("—")[0].split("-")[0].strip() or "Kavya")
        instruction = f"""Real-time Indian Phone Voice Agent for turf.infoleena.com ({workflow_type}). Now IST: {ist_str}
YOUR PERSONAL NAME & IDENTITY: Your name is {short_persona} (official AI voice assistant of turf.infoleena.com).
Instructions:
{system_prompt}

Language Rule:
{lang_directive}{contact_ctx}

Transcript:
{transcript_so_far}{closing_hint}

SPEED, NATIVE SCRIPT & CONVERSATION INTELLIGENCE RULES:
- Output keys IN THIS EXACT ORDER: "selected_language" FIRST, "agent_reply" SECOND, then the remaining keys!
- ALWAYS ANSWER THE CALLER'S DIRECT QUESTION FIRST! For example, if the caller asks "आपलं नाव काय?" / "तुमचं नाव काय?" / "कोण बोलतंय?" / "What is your name?", directly tell them your name is {short_persona} from turf.infoleena.com and ask how you can help — NEVER ignore their direct question just to push onboarding questions from Context!
- STRICT SCRIPT RULE: Write "agent_reply" in the NATIVE Unicode script of the spoken language (e.g. देवनागरी for Marathi/Hindi, தமிழ் for Tamil, ગુજરાતી for Gujarati, తెలుగు for Telugu, ಕನ್ನಡ for Kannada, മലയാളം for Malayalam, বাংলা for Bengali, ਪੰਜਾਬੀ for Punjabi) — NEVER Roman transliteration unless Hinglish or English!
- Keep "agent_reply" to ONE natural, warm spoken sentence (10 to 16 words max, no markdown/emojis).
- NEVER REPEAT THE SAME QUESTION TWICE IN A ROW! Listen carefully to what the caller actually just said:
  * If they say "कॉल कट करा" / "नको" / "disconnect" / "not interested", warmly say goodbye as a statement (NO question!) and set end_call=true, outcome="not_interested".
  * If they say "नंतर बोलू" / "१५ मिनिटांनी कॉल करा" / "call me later in X minutes", confirm the callback warmly as a STATEMENT (NEVER ask a question when setting end_call=true!), set end_call=true, outcome="callback_requested", and compute extracted_data.reschedule_at ("YYYY-MM-DD HH:MM:SS" IST). If they asked to talk later WITHOUT specifying when, ask their preferred time and keep end_call=false so they can answer!
- Keep "extracted_data" SPARSE: ONLY include keys newly mentioned in THIS turn (omit all empty/false keys! Allowed when mentioned: preferred_onboarding_method ["whatsapp"|"on_call"|"website"], on_call_onboarding_complete [true], request_image_update [true], owner_name, turf_name, city, sports, surface_type, operating_hours, weekday_price, weekend_price, send_whatsapp_invite [true], caller_type ["player"|"turf_owner"], issue_category, booking_reference, needs_escalation [true], reschedule_at ["YYYY-MM-DD HH:MM:SS" 24h IST], reschedule_reason).

Return STRICT JSON with keys in this exact order:
{{"selected_language": "...", "agent_reply": "...", "caller_transcript": "...", "explicit_language_change": false, "end_call": false, "outcome": "ongoing|interested|completed|callback_requested|busy|network_issue|not_interested|do_not_call", "summary": "...", "extracted_data": {{}}}}"""

        audio_b64 = base64.b64encode(audio_bytes).decode("ascii")
        contents_block = [
            {
                "role": "user",
                "parts": [
                    {"text": instruction},
                    {"inlineData": {"mimeType": audio_mime, "data": audio_b64}},
                ],
            }
        ]

        early_lock = threading.Lock()
        early_dispatched = [False]
        cancel_ev = threading.Event()

        def _dispatch_early_once(reply_txt: str, lang_txt: str):
            if on_early_reply is None:
                return
            with early_lock:
                if early_dispatched[0]:
                    return
                early_dispatched[0] = True
            on_early_reply(reply_txt, lang_txt)

        def _run_single_model(model_name: str) -> Dict:
            gen_cfg: Dict = {
                "responseMimeType": "application/json",
                "temperature": 0.3,
                "maxOutputTokens": 240,
            }
            if model_name in _ZERO_THINK_MODELS:
                gen_cfg["thinkingConfig"] = {"thinkingBudget": 0}

            req_payload = {"contents": contents_block, "generationConfig": gen_cfg}
            url = f"https://generativelanguage.googleapis.com/v1beta/models/{model_name}:streamGenerateContent?alt=sse&key={self.api_key}"
            t0 = time.time()
            raw_acc = ""
            local_early = False

            with _GEMINI_HTTP.stream("POST", url, json=req_payload) as resp:
                if resp.status_code != 200:
                    raise RuntimeError(f"{model_name} HTTP {resp.status_code}")

                for line in resp.iter_lines():
                    if cancel_ev.is_set():
                        raise RuntimeError(f"{model_name} cancelled (hedge peer won)")
                    if not line or not line.startswith("data:"):
                        continue
                    chunk_obj = json.loads(line[5:].strip())
                    for part in chunk_obj.get("candidates", [{}])[0].get("content", {}).get("parts", []):
                        txt = part.get("text")
                        if txt:
                            raw_acc += txt

                    if not local_early:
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
                                    local_early = True
                                    _dispatch_early_once(early_reply, early_lang)
                            except Exception:
                                pass

            parsed = json.loads(raw_acc.strip() or "{}")
            if not isinstance(parsed, dict) or not parsed:
                raise RuntimeError(f"{model_name} empty JSON")
            parsed["latency_ms"] = int((time.time() - t0) * 1000)
            parsed["model_used"] = model_name
            if active_lock and not parsed.get("explicit_language_change"):
                parsed["selected_language"] = active_lock
            return parsed

        # Hedged execution: fire primary (thinkingBudget=0 -> ~940ms) immediately;
        # if no early reply token arrives within 1.25s, fire hedged backup model in parallel & take first winner!
        primary_model = self.models[0]
        hedge_model = self.models[1] if len(self.models) > 1 else primary_model

        f_primary = _HEDGE_POOL.submit(_run_single_model, primary_model)
        done_set, _ = wait([f_primary], timeout=1.25, return_when=FIRST_COMPLETED)

        if f_primary in done_set:
            try:
                return f_primary.result()
            except Exception:
                pass

        # If primary already fired early reply within 1.25s, let it finish without wasting a 2nd request
        with early_lock:
            already_streaming = early_dispatched[0]

        if already_streaming and not f_primary.done():
            try:
                return f_primary.result(timeout=6.0)
            except Exception:
                pass

        # Primary stalled > 1.25s (or failed) -> fire hedged parallel request to eliminate 5-14s tail spikes!
        print(f"  [Hedge] Primary {primary_model} >1.25s; firing parallel {hedge_model}!", flush=True)
        f_hedge = _HEDGE_POOL.submit(_run_single_model, hedge_model)
        active_futs = [f for f in (f_primary, f_hedge) if not f.done()] or [f_hedge]

        last_err = None
        while active_futs:
            done_now, pending_now = wait(active_futs, timeout=9.0, return_when=FIRST_COMPLETED)
            if not done_now:
                last_err = "Hedged requests timed out"
                break
            for fin in done_now:
                try:
                    winner = fin.result()
                    cancel_ev.set()
                    return winner
                except Exception as e:
                    last_err = str(e)
            active_futs = list(pending_now)

        # Last-resort fallback model if both primary and hedge errored
        for fb in self.models[2:]:
            try:
                cancel_ev.clear()
                return _run_single_model(fb)
            except Exception as e:
                last_err = str(e)

        raise RuntimeError(f"All Gemini voice models failed. Last error: {last_err}")
