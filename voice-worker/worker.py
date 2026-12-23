#!/usr/bin/env python3
"""
CallingAgent — Python Hardware Voice Bridge for Quectel EC200U-CN (Jio/Airtel 4G VoLTE).
Connects USB Modem <--> Gemini Multimodal AI <--> Laravel Website (Local or Hosted HTTPS).
"""

import argparse
import os
import sys
import time
from typing import Dict, List, Optional

import requests
from dotenv import load_dotenv

from gemini_client import GeminiVoiceBrain
from modem_ec200u import QuectelEC200UModem, compute_wav_energy, stitch_call_recording
from tts_engine import SpeechSynthesizer


load_dotenv()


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

    def heartbeat(self, modem_status: Dict, active_call_id: Optional[int] = None) -> Dict:
        payload = {**modem_status, "active_call_id": active_call_id}
        resp = self.session.post(f"{self.base_url}/api/bridge/heartbeat", json=payload, timeout=8)
        resp.raise_for_status()
        return resp.json()

    def register_inbound_call(self, caller_number: str) -> Dict:
        resp = self.session.post(
            f"{self.base_url}/api/bridge/calls/inbound",
            json={"phone_number": caller_number},
            timeout=8,
        )
        resp.raise_for_status()
        return resp.json()

    def push_call_event(self, call_id: int, payload: Dict) -> Dict:
        resp = self.session.post(
            f"{self.base_url}/api/bridge/calls/{call_id}/event",
            json=payload,
            timeout=8,
        )
        resp.raise_for_status()
        return resp.json()

    def upload_recording(self, call_id: int, wav_bytes: bytes):
        files = {"recording": (f"call_{call_id}.wav", wav_bytes, "audio/wav")}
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

    system_prompt = agent.get("system_prompt") or "You are a polite, helpful AI phone assistant."
    greeting_tpl = agent.get("greeting_message") or "Hello! I am an AI assistant calling to help you today."
    greeting_text = greeting_tpl.replace("{name}", contact_name or "there").replace("  ", " ").strip()
    language = call_spec.get("language") or agent.get("language") or "Auto-Detect (All Indian Languages)"
    base_language = agent.get("base_language") or agent.get("language") or ""
    listen_seconds = float(agent.get("listen_seconds") or settings.get("listen_seconds") or 4.8)
    max_turns = int(agent.get("max_turns") or settings.get("max_turns") or 8)

    gemini_key = (settings.get("gemini_api_key") or os.getenv("GEMINI_API_KEY") or "").strip()
    gemini_model = (settings.get("gemini_model") or os.getenv("GEMINI_MODEL") or "gemini-3.1-flash-lite").strip()
    tts_engine = (agent.get("tts_engine") or settings.get("tts_engine") or os.getenv("TTS_ENGINE") or "gemini_tts").strip()
    tts_voice = (agent.get("voice_name") or settings.get("tts_voice") or os.getenv("TTS_VOICE") or "Aoede").strip()

    brain = GeminiVoiceBrain(api_key=gemini_key, preferred_model=gemini_model)
    tts = SpeechSynthesizer(api_key=gemini_key, engine=tts_engine, voice=tts_voice)

    if language and base_language and language != base_language and "auto-detect" not in language.lower():
        print(f"[Lang] Localizing greeting from {base_language!r} -> {language!r}...", flush=True)
        greeting_text = brain.localize_greeting(greeting_text, target_language=language, base_language=base_language)

    abort_requested = False

    def notify(payload: Dict) -> bool:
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

    print(f"\n=== [{direction.upper()} CALL #{call_id}] Phone: {phone} ({contact_name}) | Agent: {agent.get('name', 'Default')} ===", flush=True)

    # Pre-synthesize & upload greeting BEFORE dialing/answering for instant 0-delay greeting!
    print(f"[TTS] Synthesizing greeting: {greeting_text!r}", flush=True)
    greet_wav, greet_dur = tts.synthesize_8k_wav(greeting_text)
    modem.upload_wav("turn.wav", greet_wav)

    answered_time = None
    audio_segments: List[bytes] = []
    history: List[Dict[str, str]] = []

    try:
        if direction == "outbound":
            notify({"status": "dialing"})
            if not modem.dial(phone):
                notify({"status": "failed", "outcome": "failed", "summary": "Modem ATD dial command rejected."})
                return

            saw_call = False
            saw_ringing = False
            t_dial = time.time()
            while time.time() - t_dial < 42.0:
                if abort_requested:
                    print("[Call] Hangup requested from dashboard while dialing.", flush=True)
                    modem.hangup()
                    notify({"status": "completed", "outcome": "cancelled", "summary": "Cancelled by operator before answer."})
                    return

                st = modem.get_active_call_state()
                if st is not None:
                    saw_call = True
                    if st == 3 and not saw_ringing:
                        saw_ringing = True
                        notify({"status": "ringing"})
                    elif st == 0:
                        answered_time = time.time()
                        break
                elif saw_call:
                    notify({"status": "no_answer", "outcome": "unanswered", "summary": "Call was rejected, busy, or unanswered."})
                    return

                # Poll dashboard cancel flag lightly
                if int((time.time() - t_dial) * 2) % 4 == 0:
                    notify({})
                time.sleep(0.4)

            if not answered_time:
                modem.hangup()
                notify({"status": "no_answer", "outcome": "unanswered", "summary": "Ring timeout (42s) without pickup."})
                return
        else:
            # Inbound call
            if not modem.answer():
                notify({"status": "failed", "outcome": "failed", "summary": "Failed to answer incoming call."})
                return
            answered_time = time.time()

        print("[Call] Connected! Playing greeting...", flush=True)
        notify({"status": "in_progress", "answered": True})
        time.sleep(0.45)

        modem.play_wav_in_call("turn.wav", greet_dur, should_abort_fn=lambda: abort_requested)
        audio_segments.append(greet_wav)
        history.append({"role": "agent", "content": greeting_text})
        notify({"turn": {"role": "agent", "content": greeting_text, "latency_ms": 0}})

        silence_count = 0
        final_summary = "Conversation completed."
        final_outcome = "completed"

        for turn_idx in range(1, max_turns + 1):
            if abort_requested or modem.get_active_call_state() != 0:
                print("[Call] Call disconnected or ended by operator.", flush=True)
                break

            print(f"[Turn {turn_idx}/{max_turns}] Listening to caller ({listen_seconds:.1f}s)...", flush=True)
            caller_wav = modem.record_caller_wav(
                duration=listen_seconds,
                fname="rec.wav",
                should_abort_fn=lambda: abort_requested,
            )

            if not caller_wav or abort_requested or modem.get_active_call_state() != 0:
                print("[Call] Caller hung up during listening window.", flush=True)
                break

            audio_segments.append(caller_wav)
            peak, rms, dur = compute_wav_energy(caller_wav)
            print(f"[Turn {turn_idx}] Captured {dur:.1f}s audio (peak={peak}, rms={rms})", flush=True)

            if peak < 1100 and rms < 115:
                silence_count += 1
                if silence_count >= 2:
                    bye_msg = "I could not hear a response, so I will disconnect now. Have a wonderful day!"
                    bye_wav, bye_dur = tts.synthesize_8k_wav(bye_msg)
                    modem.upload_wav("turn.wav", bye_wav)
                    modem.play_wav_in_call("turn.wav", bye_dur)
                    audio_segments.append(bye_wav)
                    notify({"turn": {"role": "agent", "content": bye_msg, "latency_ms": 0}})
                    final_summary = "Caller connected but remained silent."
                    break
                else:
                    nudge_msg = "Hello, are you there? I am listening."
                    nudge_wav, nudge_dur = tts.synthesize_8k_wav(nudge_msg)
                    modem.upload_wav("turn.wav", nudge_wav)
                    modem.play_wav_in_call("turn.wav", nudge_dur)
                    audio_segments.append(nudge_wav)
                    history.append({"role": "agent", "content": nudge_msg})
                    notify({"turn": {"role": "agent", "content": nudge_msg, "latency_ms": 0}})
                    continue

            # Send caller audio directly to Gemini multimodal brain
            ai_res = brain.process_caller_audio(
                wav_bytes=caller_wav,
                system_prompt=system_prompt,
                language=language,
                history=history,
                contact_name=contact_name,
                context_notes=context_notes,
                workflow_type=workflow_type,
                is_last_turn=(turn_idx == max_turns),
            )

            caller_text = (ai_res.get("caller_transcript") or "").strip()
            agent_reply = (ai_res.get("agent_reply") or "").strip()
            detected_language = (ai_res.get("detected_language") or "").strip()
            end_call = bool(ai_res.get("end_call"))
            final_outcome = ai_res.get("outcome") or final_outcome
            final_summary = ai_res.get("summary") or final_summary
            extracted_data = ai_res.get("extracted_data") if isinstance(ai_res.get("extracted_data"), dict) else {}
            latency_ms = ai_res.get("latency_ms", 0)

            print(f"  Caller [{detected_language or 'auto'}]: {caller_text!r}", flush=True)
            print(f"  Agent ({latency_ms}ms): {agent_reply!r} [end={end_call}]", flush=True)
            if extracted_data:
                print(f"  Extracted ({workflow_type}): {extracted_data}", flush=True)

            if caller_text:
                silence_count = 0
                history.append({"role": "caller", "content": caller_text})
                notify({
                    "turn": {"role": "caller", "content": caller_text, "latency_ms": 0},
                    "extracted_data": extracted_data,
                    "detected_language": detected_language or None,
                })
            elif extracted_data:
                notify({"extracted_data": extracted_data, "detected_language": detected_language or None})

            if agent_reply and modem.get_active_call_state() == 0 and not abort_requested:
                reply_wav, reply_dur = tts.synthesize_8k_wav(agent_reply)
                if modem.get_active_call_state() == 0 and not abort_requested:
                    modem.upload_wav("turn.wav", reply_wav)
                    modem.play_wav_in_call("turn.wav", reply_dur, should_abort_fn=lambda: abort_requested)
                    audio_segments.append(reply_wav)
                    history.append({"role": "agent", "content": agent_reply})
                    notify({"turn": {"role": "agent", "content": agent_reply, "latency_ms": latency_ms}})

            if end_call:
                break

        duration_sec = int(time.time() - answered_time) if answered_time else 0
        modem.hangup()
        modem.delete_ufs_file("turn.wav")

        notify(
            {
                "status": "completed",
                "duration_seconds": duration_sec,
                "outcome": final_outcome if final_outcome != "ongoing" else "completed",
                "summary": final_summary,
            }
        )

        if api_client and call_id and audio_segments:
            full_wav = stitch_call_recording(audio_segments)
            api_client.upload_recording(call_id, full_wav)
            print(f"[Call #{call_id}] Uploaded full call recording ({len(full_wav)} bytes).", flush=True)

    except Exception as e:
        print(f"[Call Error] {e}", flush=True)
        modem.hangup()
        notify({"status": "failed", "outcome": "failed", "summary": f"Hardware/AI error: {e}"})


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
    poll_interval = float(os.getenv("POLL_INTERVAL_SECONDS", "2.5"))

    print(f"Starting CallingAgent USB Voice Worker -> {args.api_url}", flush=True)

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
