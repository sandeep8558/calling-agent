#!/usr/bin/env python3
"""
CallingAgent — Ultra-Low-Latency Python Hardware Voice Bridge for Quectel EC200U-CN (Jio/Airtel 4G VoLTE).
Connects USB Modem <--> Gemini Multimodal AI <--> Laravel Website (Local or Hosted HTTPS).
"""

import argparse
from concurrent.futures import Future, ThreadPoolExecutor
import os
import queue
import re
import sys
import threading
import time
from typing import Dict, List, Optional, Tuple

import requests
from dotenv import load_dotenv

from gemini_client import _INSTANT_HELPLINE_GREETINGS, GeminiVoiceBrain, warm_gemini_connection
from live_agent import GeminiLiveCallSession
from modem_ec200u import QuectelEC200UModem, stitch_call_recording
from tts_engine import SpeechSynthesizer, warm_tts_connections
from vad_audio import analyze_speech_tail, concat_8k_wavs, prepare_caller_audio


load_dotenv()

_BG_EXECUTOR = ThreadPoolExecutor(max_workers=4)


_SILENCE_NUDGES = {
    "marathi": ("हॅलो, आपण लाईनवर आहात का?", "आवाज येत नसल्यामुळे मी आता कॉल ठेवते. धन्यवाद!"),
    "hindi": ("हेलो, क्या आप मुझे सुन पा रहे हैं?", "आवाज़ न आने के कारण मैं अभी कॉल रखती हूँ। धन्यवाद!"),
    "tamil": ("ஹலோ, நீங்கள் இணைப்பில் இருக்கிறீர்களா?", "உங்கள் குரல் கேட்காததால் அழைப்பை முடிக்கிறேன். நன்றி!"),
    "gujarati": ("હેલો, શું તમે લાઇન પર છો?", "અવાજ ન આવવાને કારણે હું કૉલ મૂકું છું. આભાર!"),
    "telugu": ("హలో, మీరు లైన్‌లో ఉన్నారా?", "మీ మాట వినిపించకపోవడంతో కాల్ ముగిస్తున్నాను. ధన్యवादాలు!"),
    "kannada": ("ಹಲೋ, ನೀವು ಲೈನ್‌ನಲ್ಲಿ ಇದ್ದೀರಾ?", "ಧ್ವನಿ ಕೇಳಿಸದ ಕಾರಣ ಕರೆಯನ್ನು ಮುಗಿಸುತ್ತಿದ್ದೇನೆ. ಧನ್ಯವಾದಗಳು!"),
    "malayalam": ("ഹലോ, നിങ്ങൾ ലൈനിൽ ഉണ്ടോ?", "ശബ്ദം കേൾക്കാത്തതിനാൽ കോൾ അവസാനിപ്പിക്കുന്നു. നന്ദി!"),
    "bengali": ("হ্যালো, আপনি কি লাইনে আছেন?", "কোনো সাড়া না পাওয়ায় আমি কলটি রাখছি। ধন্যবাদ!"),
}


_BACKCHANNEL_TEXTS = {
    "marathi": "हं, नक्कीच.",
    "hindi": "जी, बिल्कुल।",
    "hinglish": "Ji, bilkul.",
    "tamil": "சரி.",
    "gujarati": "જી, ચોક્कस.",
    "telugu": "సరే.",
    "kannada": "ಸರಿ.",
    "malayalam": "ശരി.",
    "bengali": "হ্যাঁ, নিশ্চয়ই।",
    "punjabi": "ਜੀ।",
    "urdu": "جی۔",
    "nepali": "हजुर।",
    "english": "Sure.",
}


def _resolve_backchannel_phrase(lang_hint: str) -> str:
    low = (lang_hint or "").lower()
    for k, phrase in _BACKCHANNEL_TEXTS.items():
        if k in low:
            return phrase
    return "जी।"


def _localized_silence_prompts(lang_hint: str) -> Tuple[str, str]:
    low = (lang_hint or "").lower()
    for key, pair in _SILENCE_NUDGES.items():
        if key in low:
            return pair
    return ("Hello, can you hear me?", "I could not hear a response, so I will disconnect now. Thank you!")


def split_for_pipelined_tts(text: str) -> List[str]:
    """Splits a 2-sentence reply into [short_opener, remainder] so audio starts playing ~2x faster."""
    clean = " ".join(text.strip().split())
    if len(clean) <= 68:
        return [clean]

    parts = re.split(r"(?<=[.?!।])\s+", clean, maxsplit=1)
    if len(parts) == 2 and 8 <= len(parts[0]) <= 95 and len(parts[1]) >= 8:
        return [parts[0].strip(), parts[1].strip()]
    return [clean]


class BridgeAPIClient:
    def __init__(self, base_url: str, bridge_token: str):
        self.base_url = base_url.rstrip("/")
        self.session = requests.Session()
        self.session.headers.update(
            {
                "Accept": "application/json",
                "Authorization": f"Bearer {bridge_token}",
                "X-Bridge-Token": bridge_token,
            }
        )
        self._lock = threading.Lock()

    def heartbeat(self, modem_status: Dict, active_call_id: Optional[int] = None) -> Dict:
        payload = {**modem_status, "active_call_id": active_call_id}
        with self._lock:
            resp = self.session.post(f"{self.base_url}/api/bridge/heartbeat", json=payload, timeout=8)
        resp.raise_for_status()
        return resp.json()

    def register_inbound_call(self, caller_number: str) -> Dict:
        with self._lock:
            resp = self.session.post(
                f"{self.base_url}/api/bridge/calls/inbound",
                json={"phone_number": caller_number},
                timeout=8,
            )
        resp.raise_for_status()
        return resp.json()

    def push_call_event(self, call_id: int, payload: Dict) -> Dict:
        with self._lock:
            resp = self.session.post(
                f"{self.base_url}/api/bridge/calls/{call_id}/event",
                json=payload,
                timeout=8,
            )
        resp.raise_for_status()
        return resp.json()

    def upload_recording(self, call_id: int, wav_bytes: bytes):
        files = {"recording": (f"call_{call_id}.wav", wav_bytes, "audio/wav")}
        with self._lock:
            resp = self.session.post(
                f"{self.base_url}/api/bridge/calls/{call_id}/recording",
                files=files,
                timeout=20,
            )
        resp.raise_for_status()


def run_voice_conversation(
    modem: QuectelEC200UModem,
    call_spec: Dict,
    settings: Dict,
    api_client: Optional[BridgeAPIClient] = None,
    direction: str = "outbound",
):
    call_id = call_spec.get("id")
    workflow_type = call_spec.get("workflow_type") or (call_spec.get("agent") or {}).get("workflow_type") or "general"
    phone = call_spec["phone_number"]
    contact_name = call_spec.get("contact_name") or ""
    context_notes = call_spec.get("context_notes") or ""
    agent = call_spec.get("agent") or {}
    agent_name = (agent.get("name") or "Kavya").strip()

    system_prompt = agent.get("system_prompt") or "You are a polite, helpful AI phone assistant."
    greeting_tpl = agent.get("greeting_message") or "Hello! I am an AI assistant calling to help you today."
    greeting_text = greeting_tpl.replace("{name}", contact_name or "").replace("  ", " ").strip()

    language = call_spec.get("language") or agent.get("language") or "Auto-Detect (All Indian Languages)"
    locked_language = (call_spec.get("locked_language") or "").strip()
    if not locked_language and language and "auto-detect" not in language.lower():
        locked_language = language

    base_language = agent.get("base_language") or agent.get("language") or ""
    raw_listen = float(agent.get("listen_seconds") or settings.get("listen_seconds") or 3.5)
    # Natural 3.2s - 3.8s speaking window so caller sentences are never cut off mid-word
    listen_seconds = min(max(raw_listen, 3.0), 3.8)
    max_turns = int(agent.get("max_turns") or settings.get("max_turns") or 10)

    gemini_key = (settings.get("gemini_api_key") or os.getenv("GEMINI_API_KEY") or "").strip()
    gemini_model = (settings.get("gemini_model") or os.getenv("GEMINI_MODEL") or "gemini-3.1-flash-lite").strip()
    tts_engine = (agent.get("tts_engine") or settings.get("tts_engine") or os.getenv("TTS_ENGINE") or "gemini_tts").strip()
    tts_voice = (agent.get("voice_name") or settings.get("tts_voice") or os.getenv("TTS_VOICE") or "Aoede").strip()

    brain = GeminiVoiceBrain(api_key=gemini_key, preferred_model=gemini_model)
    tts = SpeechSynthesizer(api_key=gemini_key, engine=tts_engine, voice=tts_voice)

    target_greet_lang = locked_language or language
    if target_greet_lang and "auto-detect" not in target_greet_lang.lower() and target_greet_lang != base_language:
        print(f"[Lang] Localizing greeting into remembered language {target_greet_lang!r}...", flush=True)
        greeting_text = brain.localize_greeting(greeting_text, target_language=target_greet_lang, base_language=base_language)

    abort_requested = False
    pending_event_futures: List[Future] = []

    def notify_sync(payload: Dict) -> bool:
        nonlocal abort_requested
        if not api_client or not call_id:
            return False
        try:
            res = api_client.push_call_event(call_id, payload)
            if res.get("should_hangup"):
                abort_requested = True
            return abort_requested
        except Exception as e:
            print(f"[Bridge] Event sync warning: {e}", flush=True)
            return False

    def notify_async(payload: Dict):
        if api_client and call_id:
            pending_event_futures.append(_BG_EXECUTOR.submit(notify_sync, payload))

    print(
        f"\n=== [{direction.upper()} CALL #{call_id}] Phone: {phone} ({contact_name}) | "
        f"Lang: {locked_language or 'Auto-Detect'} | Listen: {listen_seconds:.1f}s ===",
        flush=True,
    )

    answered_time = None
    audio_segments: List[bytes] = []
    history: List[Dict[str, str]] = []

    try:
        if direction == "outbound":
            # Synthesize & upload greeting BEFORE dialing so greeting plays at 0ms on pickup!
            t_tts = time.time()
            greet_wav, greet_dur = tts.synthesize_8k_wav(greeting_text, language_hint=target_greet_lang)
            modem.upload_wav("turn_a.wav", greet_wav)
            print(f"[TTS] Greeting ready in {int((time.time() - t_tts) * 1000)}ms: {greeting_text!r}", flush=True)

            notify_async({"status": "dialing"})
            if not modem.dial(phone):
                notify_sync({"status": "failed", "outcome": "failed", "summary": "Modem ATD dial command rejected."})
                return

            saw_call = False
            saw_ringing = False
            t_dial = time.time()
            while time.time() - t_dial < 42.0:
                if abort_requested:
                    modem.hangup()
                    notify_sync({"status": "completed", "outcome": "cancelled", "summary": "Cancelled by operator before answer."})
                    return

                st = modem.get_active_call_state()
                if st is not None:
                    saw_call = True
                    if st == 3 and not saw_ringing:
                        saw_ringing = True
                        notify_async({"status": "ringing"})
                    elif st == 0:
                        answered_time = time.time()
                        break
                elif saw_call:
                    notify_sync({"status": "no_answer", "outcome": "unanswered", "summary": "Call was rejected, busy, or unanswered."})
                    return

                if int((time.time() - t_dial) * 2) % 6 == 0:
                    notify_async({})
                time.sleep(0.35)

            if not answered_time:
                modem.hangup()
                notify_sync({"status": "no_answer", "outcome": "unanswered", "summary": "Ring timeout (42s) without pickup."})
                return
        else:
            # Inbound call: synthesize greeting (~0.5ms cached or ~200ms PyAV fast TTS) and answer immediately
            t_tts = time.time()
            greet_wav, greet_dur = tts.synthesize_8k_wav(greeting_text, language_hint=target_greet_lang)
            modem.upload_wav("turn_a.wav", greet_wav)
            print(f"[TTS] Inbound greeting ready in {int((time.time() - t_tts) * 1000)}ms", flush=True)

            if not modem.answer():
                notify_sync({"status": "failed", "outcome": "failed", "summary": "Failed to answer incoming call."})
                return
            answered_time = time.time()

        print("[Call] Connected! Playing greeting...", flush=True)
        notify_async({"status": "in_progress", "answered": True})
        time.sleep(0.18)

        modem.play_wav_in_call("turn_a.wav", greet_dur, should_abort_fn=lambda: abort_requested)
        audio_segments.append(greet_wav)
        history.append({"role": "agent", "content": greeting_text})
        notify_async({"turn": {"role": "agent", "content": greeting_text, "latency_ms": 0}})

        # Pre-upload 0ms instant backchannel ('हं, नक्कीच.' / 'जी, बिल्कुल।' / 'சரி.') onto UFS:ack.wav once!
        ack_lang_uploaded = ""
        ack_ready = False

        def _sync_ack_on_modem(lang_for_ack: str):
            nonlocal ack_lang_uploaded, ack_ready
            phrase = _resolve_backchannel_phrase(lang_for_ack)
            if phrase == ack_lang_uploaded and ack_ready:
                return
            try:
                ack_wav, _ = tts.synthesize_8k_wav(phrase, language_hint=lang_for_ack)
                if modem.upload_wav("ack.wav", ack_wav):
                    ack_lang_uploaded = phrase
                    ack_ready = True
            except Exception:
                pass

        _sync_ack_on_modem(locked_language or language)

        engine_mode = (os.getenv("VOICE_ENGINE_MODE") or "hedged_fast").strip().lower()
        live_session: Optional[GeminiLiveCallSession] = None
        if engine_mode == "gemini_live":
            live_session = GeminiLiveCallSession(
                api_key=gemini_key,
                system_prompt=system_prompt,
                agent_name=agent_name,
                voice_name=tts_voice,
                locked_language=locked_language,
                contact_name=contact_name,
                context_notes=context_notes,
                workflow_type=workflow_type,
            )
            if not live_session.connect():
                live_session = None

        silence_count = 0
        final_summary = "Conversation completed."
        final_outcome = "completed"
        base_slice_sec = min(max(listen_seconds * 0.60, 1.9), 2.2)

        for turn_idx in range(1, max_turns + 1):
            if abort_requested or modem.get_active_call_state() != 0:
                print("[Call] Call disconnected or ended by operator.", flush=True)
                break

            t_rec0 = time.time()
            caller_wav = modem.record_caller_adaptive(
                tail_analyzer_fn=analyze_speech_tail,
                concat_fn=concat_8k_wavs,
                base_slice=base_slice_sec,
                ext_slice=1.45,
                should_abort_fn=lambda: abort_requested,
            )
            rec_elapsed = time.time() - t_rec0

            if not caller_wav or abort_requested or modem.get_active_call_state() != 0:
                print("[Call] Caller hung up during listening window.", flush=True)
                break

            audio_segments.append(caller_wav)
            t_turn0 = time.time()
            has_speech, trimmed_audio, trimmed_mime, trimmed_dur, peak, rms = prepare_caller_audio(caller_wav)
            print(
                f"[Turn {turn_idx}/{max_turns}] Adaptive listen {rec_elapsed:.2f}s -> "
                f"VAD speech={has_speech} ({trimmed_dur:.1f}s {trimmed_mime}, {len(trimmed_audio)}B, peak={peak}, rms={rms})",
                flush=True,
            )

            if not has_speech:
                silence_count += 1
                nudge_msg, bye_msg = _localized_silence_prompts(locked_language or language)
                slot_sil = "turn_a.wav" if (turn_idx % 2 == 1) else "turn_b.wav"
                if silence_count >= 2:
                    bye_wav, bye_dur = tts.synthesize_8k_wav(bye_msg, language_hint=locked_language or language)
                    if modem.upload_wav(slot_sil, bye_wav):
                        modem.play_wav_in_call(slot_sil, bye_dur)
                        audio_segments.append(bye_wav)
                        notify_async({"turn": {"role": "agent", "content": bye_msg, "latency_ms": 0}})
                    final_summary = "Caller connected but remained silent."
                    break
                else:
                    nudge_wav, nudge_dur = tts.synthesize_8k_wav(nudge_msg, language_hint=locked_language or language)
                    if modem.upload_wav(slot_sil, nudge_wav):
                        modem.play_wav_in_call(slot_sil, nudge_dur)
                        audio_segments.append(nudge_wav)
                        history.append({"role": "agent", "content": nudge_msg})
                        notify_async({"turn": {"role": "agent", "content": nudge_msg, "latency_ms": 0}})
                    continue

            # Instant 0ms backchannel ('हं, नक्कीच.' / 'जी, बिल्कुल।') plays immediately while AI thinks!
            played_backchannel = False
            if ack_ready and not abort_requested:
                played_backchannel = modem.start_wav_nonblocking("ack.wav")

            slot_wav = "turn_a.wav" if (turn_idx % 2 == 1) else "turn_b.wav"

            # Optional Gemini Live native speech-to-speech path (automatic fallback to hedged_fast!)
            if live_session is not None:
                try:
                    live_wav, live_dur, live_meta = live_session.send_audio_turn(trimmed_audio)
                    if played_backchannel:
                        modem.stop_playback()
                    if modem.upload_wav(slot_wav, live_wav):
                        total_pause_ms = int((time.time() - t_turn0) * 1000)
                        modem.play_wav_in_call(slot_wav, live_dur, should_abort_fn=lambda: abort_requested)
                        audio_segments.append(live_wav)
                        c_tx = live_meta.get("caller_transcript") or "(voice)"
                        a_tx = live_meta.get("agent_reply") or "(spoken audio)"
                        history.append({"role": "caller", "content": c_tx})
                        history.append({"role": "agent", "content": a_tx})
                        notify_async(
                            {
                                "messages": [
                                    {"role": "caller", "content": c_tx, "latency_ms": 0},
                                    {"role": "agent", "content": a_tx, "latency_ms": total_pause_ms},
                                ],
                                "extracted_data": live_meta.get("extracted_data") or {},
                                "selected_language": live_meta.get("selected_language") or locked_language or None,
                                "explicit_language_change": bool(live_meta.get("explicit_language_change")),
                            }
                        )
                        if live_meta.get("outcome"):
                            final_outcome = live_meta["outcome"]
                        if live_meta.get("summary"):
                            final_summary = live_meta["summary"]
                        if live_meta.get("end_call"):
                            break
                        continue
                except Exception as live_err:
                    print(f"  [Gemini Live Fallback -> Hedged Fast] {live_err}", flush=True)
                    live_session.close()
                    live_session = None

            # Early-stream parallel TTS queue + Hedged thinkingBudget=0 LLM (~1.15s total processing!)
            seg_queue: "queue.Queue[Optional[Tuple[bytes, float]]]" = queue.Queue()
            tts_started = threading.Event()

            def _launch_parallel_tts(reply_str: str, lang_hint: str):
                if tts_started.is_set() or not reply_str:
                    return
                tts_started.set()
                early_ms = int((time.time() - t_turn0) * 1000)
                print(f"  [SSE Early Reply @ {early_ms}ms] Starting parallel PyAV TTS [{lang_hint}]...", flush=True)

                def _produce_tts():
                    try:
                        for seg_item in tts.stream_8k_wav_segments(reply_str, language_hint=lang_hint):
                            if abort_requested:
                                break
                            seg_queue.put(seg_item)
                    except Exception as tts_err:
                        print(f"  [TTS Stream Error] {tts_err}", flush=True)
                    finally:
                        seg_queue.put(None)

                _BG_EXECUTOR.submit(_produce_tts)

            ai_res = brain.process_caller_audio(
                audio_bytes=trimmed_audio,
                system_prompt=system_prompt,
                language=locked_language or language,
                history=history,
                contact_name=contact_name,
                context_notes=context_notes,
                workflow_type=workflow_type,
                is_last_turn=(turn_idx == max_turns),
                locked_language=locked_language,
                audio_mime=trimmed_mime,
                on_early_reply=_launch_parallel_tts,
                agent_name=agent_name,
            )

            caller_text = (ai_res.get("caller_transcript") or "").strip()
            agent_reply = (ai_res.get("agent_reply") or "").strip()
            selected_lang = (ai_res.get("selected_language") or ai_res.get("detected_language") or "").strip()
            explicit_switch = bool(ai_res.get("explicit_language_change"))
            end_call = bool(ai_res.get("end_call"))
            final_outcome = ai_res.get("outcome") or final_outcome
            final_summary = ai_res.get("summary") or final_summary
            extracted_data = ai_res.get("extracted_data") if isinstance(ai_res.get("extracted_data"), dict) else {}
            latency_ms = ai_res.get("latency_ms", 0)
            model_used = ai_res.get("model_used", "gemini-3.1-flash-lite")

            lang_changed_now = False
            if selected_lang and "auto-detect" not in selected_lang.lower():
                if explicit_switch or not locked_language:
                    locked_language = selected_lang
                    lang_changed_now = True
                    print(f"  [Lang Lock] Customer language locked to: {locked_language!r}", flush=True)

            print(f"  Caller [{locked_language or selected_lang or 'auto'}]: {caller_text!r}", flush=True)
            print(f"  Agent ({model_used} {latency_ms}ms): {agent_reply!r} [end={end_call}]", flush=True)
            if extracted_data:
                print(f"  Extracted: {extracted_data}", flush=True)

            if caller_text:
                silence_count = 0
                history.append({"role": "caller", "content": caller_text})
                notify_async(
                    {
                        "turn": {"role": "caller", "content": caller_text, "latency_ms": 0},
                        "extracted_data": extracted_data,
                        "selected_language": locked_language or selected_lang or None,
                        "detected_language": locked_language or selected_lang or None,
                        "explicit_language_change": explicit_switch,
                    }
                )
            elif extracted_data or selected_lang:
                notify_async(
                    {
                        "extracted_data": extracted_data,
                        "selected_language": locked_language or selected_lang or None,
                        "detected_language": locked_language or selected_lang or None,
                        "explicit_language_change": explicit_switch,
                    }
                )

            if agent_reply and not abort_requested:
                _launch_parallel_tts(agent_reply, locked_language or selected_lang or language)

                first_seg = True
                total_pause_ms = 0
                while not abort_requested:
                    try:
                        item = seg_queue.get(timeout=8.0)
                    except queue.Empty:
                        break
                    if item is None:
                        break

                    seg_wav, seg_dur = item
                    if not modem.upload_wav(slot_wav, seg_wav):
                        print("  [Call] Caller disconnected during WAV upload.", flush=True)
                        abort_requested = True
                        break
                    if first_seg:
                        if played_backchannel:
                            modem.stop_playback()
                        total_pause_ms = int((time.time() - t_turn0) * 1000)
                        print(
                            f"  [Telemetry] listen={int(rec_elapsed*1000)}ms | llm={latency_ms}ms | "
                            f"total_turn_pause={total_pause_ms}ms (0ms backchannel={'yes' if played_backchannel else 'no'})",
                            flush=True,
                        )
                        first_seg = False
                    played = modem.play_wav_in_call(slot_wav, seg_dur, should_abort_fn=lambda: abort_requested)
                    audio_segments.append(seg_wav)
                    if not played:
                        break

                if not first_seg:
                    history.append({"role": "agent", "content": agent_reply})
                    notify_async({"turn": {"role": "agent", "content": agent_reply, "latency_ms": total_pause_ms}})

            if lang_changed_now and not end_call and not abort_requested:
                _sync_ack_on_modem(locked_language)

            if end_call:
                break

        if live_session is not None:
            live_session.close()

        duration_sec = int(time.time() - answered_time) if answered_time else 0
        modem.hangup()

        # Drain background turn events before posting final completed call status
        for fut in pending_event_futures:
            try:
                fut.result(timeout=4.0)
            except Exception:
                pass

        # Final completion event runs synchronously so all turn events & CRM rescheduling complete cleanly
        notify_sync(
            {
                "status": "completed",
                "duration_seconds": duration_sec,
                "outcome": final_outcome if final_outcome != "ongoing" else "completed",
                "summary": final_summary,
                "selected_language": locked_language or None,
            }
        )

        if api_client and call_id and audio_segments:
            full_wav = stitch_call_recording(audio_segments)
            api_client.upload_recording(call_id, full_wav)
            print(f"[Call #{call_id}] Uploaded full call recording ({len(full_wav)} bytes).", flush=True)

    except Exception as e:
        print(f"[Call Error] {e}", flush=True)
        modem.hangup()
        notify_sync({"status": "failed", "outcome": "failed", "summary": f"Hardware/AI error: {e}"})


def main():
    parser = argparse.ArgumentParser(description="CallingAgent EC200U-CN USB Voice Worker")
    parser.add_argument("--api-url", default=os.getenv("API_BASE_URL", "http://127.0.0.1:8000"))
    parser.add_argument("--token", default=os.getenv("BRIDGE_TOKEN", ""))
    parser.add_argument("--once", action="store_true", help="Run a single heartbeat diagnostic and exit")
    args = parser.parse_args()

    if not args.token:
        print("ERROR: BRIDGE_TOKEN is required in .env or --token", file=sys.stderr)
        sys.exit(1)

    modem = QuectelEC200UModem()
    api = BridgeAPIClient(args.api_url, args.token)
    poll_interval = float(os.getenv("POLL_INTERVAL_SECONDS", "2.0"))

    print(f"Starting CallingAgent USB Voice Worker -> {args.api_url}", flush=True)
    _BG_EXECUTOR.submit(warm_tts_connections)
    _BG_EXECUTOR.submit(warm_gemini_connection, os.getenv("GEMINI_API_KEY", "").strip())

    while True:
        try:
            status = modem.get_status()
            hb = api.heartbeat(status)
            settings = hb.get("settings") or {}

            if args.once:
                print("Heartbeat OK:", status, "Settings loaded:", bool(settings))
                break

            # 1. Check incoming phone call on SIM if auto-answer is enabled
            if status["modem_connected"] and settings.get("auto_answer_inbound"):
                caller = modem.check_incoming_call()
                if caller:
                    print(f"[Inbound] Incoming call detected from {caller}!", flush=True)
                    inbound_spec = api.register_inbound_call(caller)
                    if inbound_spec and inbound_spec.get("call"):
                        run_voice_conversation(
                            modem=modem,
                            call_spec=inbound_spec["call"],
                            settings=settings,
                            api_client=api,
                            direction="inbound",
                        )
                        continue

            # 2. Check queued outbound call from website
            next_call = hb.get("next_outbound_call")
            if next_call and status["modem_connected"]:
                run_voice_conversation(
                    modem=modem,
                    call_spec=next_call,
                    settings=settings,
                    api_client=api,
                    direction="outbound",
                )
                continue

        except KeyboardInterrupt:
            print("\nStopping Voice Worker...", flush=True)
            modem.close()
            break
        except Exception as e:
            print(f"[Worker Loop Warning] {e}", flush=True)
            if args.once:
                sys.exit(1)

        time.sleep(poll_interval)


if __name__ == "__main__":
    main()
