import io
import math
import struct
import time
import wave
from typing import Dict, List, Optional, Tuple

import usb.core
import usb.util


QUECTEL_VID = 0x2C7C
EC200U_PID = 0x0901
AT_INTERFACE = 2
EP_IN = 0x84
EP_OUT = 0x02


def compute_wav_energy(wav_bytes: bytes) -> Tuple[int, int, float]:
    """Returns (peak, rms, duration_sec) of an 8kHz 16-bit PCM WAV byte buffer."""
    try:
        with wave.open(io.BytesIO(wav_bytes), "rb") as wf:
            n = wf.getnframes()
            rate = wf.getframerate() or 8000
            pcm = wf.readframes(n)
            if len(pcm) < 4:
                return 0, 0, 0.0
            samples = struct.unpack(f"<{len(pcm) // 2}h", pcm)
            peak = max((abs(s) for s in samples), default=0)
            rms = int(math.sqrt(sum(s * s for s in samples) / max(len(samples), 1)))
            return peak, rms, n / float(rate)
    except Exception:
        return 0, 0, 0.0


def stitch_call_recording(segments: List[bytes]) -> bytes:
    """Combines multiple 8kHz 16-bit mono WAV segments into one complete call recording WAV."""
    silence_gap = b"\x00\x00" * int(8000 * 0.25)  # 250ms pause between turns
    pcm_chunks: List[bytes] = []

    for seg in segments:
        try:
            with wave.open(io.BytesIO(seg), "rb") as wf:
                pcm_chunks.append(wf.readframes(wf.getnframes()))
                pcm_chunks.append(silence_gap)
        except Exception:
            continue

    buf = io.BytesIO()
    with wave.open(buf, "wb") as out:
        out.setnchannels(1)
        out.setsampwidth(2)
        out.setframerate(8000)
        out.writeframes(b"".join(pcm_chunks))
    return buf.getvalue()


class QuectelEC200UModem:
    """Direct libusb/pyusb driver for 7Semi Quectel EC200U-CN VoLTE voice calls on macOS & Linux."""

    def __init__(self):
        self.dev = None
        self.claimed = False

    def connect(self) -> bool:
        if self.claimed and self.dev is not None:
            try:
                if "OK" in self.send_at("AT", wait=0.1, max_wait=0.8):
                    return True
            except Exception:
                self.close()

        self.dev = usb.core.find(idVendor=QUECTEL_VID, idProduct=EC200U_PID)
        if self.dev is None:
            self.claimed = False
            return False

        try:
            if self.dev.is_kernel_driver_active(AT_INTERFACE):
                self.dev.detach_kernel_driver(AT_INTERFACE)
        except Exception:
            pass

        usb.util.claim_interface(self.dev, AT_INTERFACE)
        self.claimed = True
        self.send_at("AT", wait=0.05, max_wait=1.0)
        self.send_at("AT+CLIP=1", wait=0.05, max_wait=1.0)
        self.send_at("AT+CLVL=5", wait=0.05, max_wait=1.0)
        self.cleanup_stale_wavs()
        return True

    def cleanup_stale_wavs(self):
        """Purges leftover UFS:*.wav files on connect so the 1.49 MB UFS flash partition never fills up."""
        try:
            listing = self.send_at('AT+QFLST="*"', 0.02, 1.2)
            for line in listing.splitlines():
                if "+QFLST:" in line and ".wav" in line.lower():
                    qparts = line.split('"')
                    if len(qparts) >= 2:
                        fname = qparts[1].replace("UFS:", "")
                        self.delete_ufs_file(fname)
        except Exception:
            pass

    def close(self):
        if self.dev is not None and self.claimed:
            try:
                usb.util.release_interface(self.dev, AT_INTERFACE)
            except Exception:
                pass
        self.claimed = False
        self.dev = None

    def drain(self, timeout_ms: int = 20) -> str:
        if not self.dev:
            return ""
        buf = b""
        while True:
            try:
                chunk = bytes(self.dev.read(EP_IN, 8192, timeout=timeout_ms))
                if not chunk:
                    break
                buf += chunk
            except Exception:
                break
        return buf.decode(errors="replace")

    def send_at(self, cmd: str, wait: float = 0.015, max_wait: float = 2.0) -> str:
        if not self.dev:
            raise RuntimeError("Modem not connected")
        self.drain(12)
        self.dev.write(EP_OUT, (cmd + "\r\n").encode("utf-8"), timeout=1000)
        t0 = time.time()
        out = ""
        while time.time() - t0 < max_wait:
            if wait > 0:
                time.sleep(min(wait, 0.03))
            out += self.drain(25)
            if any(tok in out for tok in ("OK", "ERROR", "NO CARRIER", "BUSY", "NO ANSWER")):
                break
        return out.strip()

    def get_status(self) -> Dict:
        if not self.connect():
            return {
                "modem_connected": False,
                "device_name": "Quectel EC200U-CN (Disconnected)",
                "firmware": "",
                "sim_number": "",
                "carrier": "",
                "network_type": "",
                "band": "",
                "operator_code": "",
                "registration": "Disconnected",
                "signal_csq": 0,
                "rsrp": None,
                "rsrq": None,
                "sinr": None,
                "volte_ready": False,
            }

        fw_raw = self.send_at("AT+QGMR", 0.1, 1.0)
        fw = next((l.strip() for l in fw_raw.splitlines() if "EC200U" in l), "EC200U-CN")

        csq_raw = self.send_at("AT+CSQ", 0.1, 1.0)
        csq = 0
        for l in csq_raw.splitlines():
            if "+CSQ:" in l:
                try:
                    csq = int(l.split(":")[1].split(",")[0].strip())
                except Exception:
                    csq = 0

        # Extended LTE signal metrics: +QCSQ: "LTE",<rssi>,<rsrp>,<sinr>,<rsrq>
        rsrp, rsrq, sinr = None, None, None
        qcsq_raw = self.send_at("AT+QCSQ", 0.1, 1.0)
        for l in qcsq_raw.splitlines():
            if "+QCSQ:" in l and "NOSERVICE" not in l.upper():
                try:
                    parts = [p.strip().strip('"') for p in l.split(":", 1)[1].split(",")]
                    if len(parts) >= 5:
                        rsrp = int(parts[2])
                        sinr = int(parts[3])
                        rsrq = int(parts[4])
                except Exception:
                    pass

        # Network band & RAT info: +QNWINFO: "FDD LTE","405864","LTE BAND 3",1300
        network_type, operator_code, band = "4G LTE", "", ""
        qnw_raw = self.send_at("AT+QNWINFO", 0.1, 1.0)
        for l in qnw_raw.splitlines():
            if "+QNWINFO:" in l and "NO SERVICE" not in l.upper():
                try:
                    parts = [p.strip().strip('"') for p in l.split(":", 1)[1].split(",")]
                    if len(parts) >= 3:
                        network_type = parts[0] or "4G LTE"
                        operator_code = parts[1]
                        band = parts[2]
                except Exception:
                    pass

        cereg_raw = self.send_at("AT+CEREG?", 0.1, 1.0)
        reg_map = {
            "0": "Not Registered",
            "1": "Registered (Home)",
            "2": "Searching Network...",
            "3": "Registration Denied",
            "4": "Unknown",
            "5": "Registered (Roaming)",
        }
        registration = "Unknown"
        for l in cereg_raw.splitlines():
            if "+CEREG:" in l:
                parts = [p.strip() for p in l.split(":", 1)[1].split(",")]
                if len(parts) >= 2:
                    registration = reg_map.get(parts[1], f"Status {parts[1]}")

        cops_raw = self.send_at("AT+COPS?", 0.1, 1.0)
        carrier = ""
        if '"' in cops_raw:
            parts = cops_raw.split('"')
            if len(parts) >= 2:
                carrier = parts[1]

        cnum_raw = self.send_at("AT+CNUM", 0.1, 1.0)
        sim_num = ""
        if "+CNUM:" in cnum_raw:
            qparts = cnum_raw.split('"')
            if len(qparts) >= 4:
                sim_num = qparts[3]

        cireg_raw = self.send_at("AT+CIREG?", 0.1, 1.0)
        volte_ready = ",1," in cireg_raw or cireg_raw.endswith(",1")

        return {
            "modem_connected": True,
            "device_name": "7Semi Quectel EC200U-CN",
            "firmware": fw,
            "sim_number": sim_num,
            "carrier": carrier or "4G LTE",
            "network_type": network_type,
            "band": band,
            "operator_code": operator_code,
            "registration": registration,
            "signal_csq": csq if csq != 99 else 0,
            "rsrp": rsrp,
            "rsrq": rsrq,
            "sinr": sinr,
            "volte_ready": volte_ready,
        }

    def check_incoming_call(self) -> Optional[str]:
        """Checks AT+CLCC for an incoming ringing call (dir=1, stat=4). Returns caller number or 'Unknown'."""
        clcc = self.send_at("AT+CLCC", 0.1, 1.0)
        if "+CLCC:" not in clcc:
            return None
        for line in clcc.splitlines():
            line = line.strip()
            if line.startswith("+CLCC:"):
                # +CLCC: <id>,<dir>,<stat>,<mode>,<mpty>[,<number>,<type>]
                body = line.split(":", 1)[1]
                parts = [p.strip() for p in body.split(",")]
                if len(parts) >= 3 and parts[1] == "1" and parts[2] == "4":
                    if len(parts) >= 6:
                        return parts[5].strip('"') or "Unknown"
                    return "Unknown"
        return None

    def get_active_call_state(self) -> Optional[int]:
        """Returns CLCC stat integer: 0=active, 2=dialing, 3=alerting/ringing, 4=incoming, None=no call."""
        clcc = self.send_at("AT+CLCC", 0.12, 1.2)
        if "+CLCC:" not in clcc:
            return None
        for line in clcc.splitlines():
            line = line.strip()
            if line.startswith("+CLCC:"):
                parts = [p.strip() for p in line.split(":", 1)[1].split(",")]
                if len(parts) >= 3:
                    try:
                        return int(parts[2])
                    except ValueError:
                        return None
        return None

    def dial(self, phone_number: str) -> bool:
        clean_num = "".join(ch for ch in phone_number if ch.isdigit() or ch == "+")
        resp = self.send_at(f"ATD{clean_num};", 0.25, 2.0)
        return "OK" in resp and "ERROR" not in resp

    def answer(self) -> bool:
        resp = self.send_at("ATA", 0.25, 2.0)
        return "OK" in resp

    def hangup(self):
        try:
            self.send_at("AT+QPSND=0", 0.1, 0.8)
            self.send_at("AT+QAUDRD=0", 0.1, 0.8)
            self.send_at("ATH", 0.2, 1.5)
        except Exception:
            pass

    def delete_ufs_file(self, fname: str):
        self.send_at(f'AT+QFDEL="{fname}"', 0.01, 0.6)

    def _avoid_usb_zlp_boundary(self, wav_bytes: bytes) -> bytes:
        """Pads 2 silent PCM bytes if len(wav_bytes) is an exact multiple of 64 to prevent USB bulk ZLP stalls."""
        if len(wav_bytes) < 44 or (len(wav_bytes) % 64) != 0 or not wav_bytes.startswith(b"RIFF"):
            return wav_bytes
        riff_size = struct.unpack_from("<I", wav_bytes, 4)[0] + 2
        data_pos = wav_bytes.find(b"data", 12, 64)
        if data_pos == -1:
            return wav_bytes
        data_size = struct.unpack_from("<I", wav_bytes, data_pos + 4)[0] + 2
        ba = bytearray(wav_bytes)
        struct.pack_into("<I", ba, 4, riff_size)
        struct.pack_into("<I", ba, data_pos + 4, data_size)
        ba.extend(b"\x00\x00")
        return bytes(ba)

    def upload_wav(self, fname: str, wav_bytes: bytes) -> bool:
        """
        Uploads an 8kHz mono WAV to UFS:<fname> safely.
        Returns False gracefully if caller hung up mid-upload instead of crashing the call!
        """
        wav_bytes = self._avoid_usb_zlp_boundary(wav_bytes)

        for attempt in range(2):
            self.delete_ufs_file(fname)
            pre_urc = self.drain(12)
            if "NO CARRIER" in pre_urc:
                return False

            self.dev.write(EP_OUT, f'AT+QFUPL="{fname}",{len(wav_bytes)},3\r\n'.encode("utf-8"), timeout=1000)

            resp = b""
            t0 = time.time()
            while time.time() - t0 < 2.2:
                try:
                    resp += bytes(self.dev.read(EP_IN, 1024, timeout=30))
                    if b"CONNECT" in resp or b"ERROR" in resp or b"NO CARRIER" in resp:
                        break
                except Exception:
                    pass

            if b"NO CARRIER" in resp:
                return False
            if b"CONNECT" not in resp:
                if attempt == 0:
                    time.sleep(0.05)
                    continue
                return False

            # Critical 85ms mux switch settle so RIFF header byte 0 is preserved
            time.sleep(0.085)
            for i in range(0, len(wav_bytes), 8192):
                self.dev.write(EP_OUT, wav_bytes[i : i + 8192], timeout=2500)

            out = b""
            t1 = time.time()
            while time.time() - t1 < 3.8:
                try:
                    out += bytes(self.dev.read(EP_IN, 2048, timeout=40))
                    if (b"+QFUPL:" in out and b"OK" in out) or b"ERROR" in out or b"NO CARRIER" in out:
                        break
                except Exception:
                    pass

            txt = out.decode(errors="replace")
            if "NO CARRIER" in txt:
                return False
            if f"+QFUPL: {len(wav_bytes)}" in txt:
                return True
            if attempt == 0:
                time.sleep(0.06)

        print(f"[Modem Warning] WAV upload retry exhausted on {fname} ({len(wav_bytes)}B)", flush=True)
        return False

    def start_wav_nonblocking(self, fname: str) -> bool:
        """Fires UFS:<fname> playback (e.g. 0ms pre-uploaded backchannel 'जी...') and returns immediately (~15ms)!"""
        resp = self.send_at(f'AT+QPSND=1,"UFS:{fname}",0,1,0', 0.012, 0.8)
        return "ERROR" not in resp and "+QPSND: 0," not in resp and "NO CARRIER" not in resp

    def stop_playback(self):
        """Stops any currently playing backchannel before starting the main reply WAV."""
        self.send_at("AT+QPSND=0", 0.01, 0.5)

    def play_wav_in_call(self, fname: str, duration: float, should_abort_fn=None) -> bool:
        """Plays UFS:<fname> into the active call uplink (ulmute=1 unmuted, dlmute=0)."""
        resp = self.send_at(f'AT+QPSND=1,"UFS:{fname}",0,1,0', 0.015, 1.5)
        if "ERROR" in resp or "+QPSND: 0," in resp or "NO CARRIER" in resp:
            return False

        t0 = time.time()
        while time.time() - t0 < duration + 1.0:
            if should_abort_fn and should_abort_fn():
                self.send_at("AT+QPSND=0", 0.02, 0.6)
                return False
            urc = self.drain(45)
            if "+QPSND: 0" in urc or "NO CARRIER" in urc:
                break
        return True

    def record_caller_wav(self, duration: float = 2.1, fname: str = "rec.wav", should_abort_fn=None) -> Optional[bytes]:
        """Records caller voice from active VoLTE call and downloads WAV bytes over USB 2.0."""
        self.delete_ufs_file(fname)
        r = self.send_at(f'AT+QAUDRD=1,"{fname}",13,1', 0.015, 1.2)
        if "OK" not in r or "ERROR" in r:
            return None

        t0 = time.time()
        aborted = False
        while True:
            rem = duration - (time.time() - t0)
            if rem <= 0:
                break
            if should_abort_fn and should_abort_fn():
                aborted = True
                break
            wait_ms = max(10, min(45, int(rem * 1000)))
            urc = self.drain(wait_ms)
            if "NO CARRIER" in urc:
                aborted = True
                break

        self.send_at("AT+QAUDRD=0", 0.015, 0.9)
        if aborted and self.get_active_call_state() != 0:
            return None

        # Download UFS:<fname> over USB bulk with tight 35ms chunks
        self.drain(10)
        self.dev.write(EP_OUT, f'AT+QFDWL="UFS:{fname}"\r\n'.encode("utf-8"), timeout=1000)
        raw = b""
        td = time.time()
        while time.time() - td < 2.8:
            try:
                chunk = bytes(self.dev.read(EP_IN, 16384, timeout=35))
                if not chunk:
                    break
                raw += chunk
                if b"+QFDWL:" in raw and raw.rstrip().endswith(b"OK"):
                    break
            except Exception:
                if (b"+QFDWL:" in raw and b"OK" in raw) or b"ERROR" in raw:
                    break

        if b"CONNECT" not in raw or b"+QFDWL:" not in raw:
            return None

        idx = raw.find(b"CONNECT")
        nl = raw.find(b"\n", idx)
        end_idx = raw.rfind(b"+QFDWL:")
        wav_bytes = raw[nl + 1 : end_idx].rstrip(b"\r\n")
        return wav_bytes if wav_bytes.startswith(b"RIFF") else None

    def record_caller_adaptive(
        self,
        tail_analyzer_fn,
        concat_fn,
        base_slice: float = 2.1,
        ext_slice: float = 1.45,
        should_abort_fn=None,
    ) -> Optional[bytes]:
        """
        Smart Adaptive Endpointing over EC200U-CN:
          - Finishes in 2.1s on short utterances ('हो', 'आपलं नाव काय?', 'एक घंटे में') — saving ~1.4s!
          - Automatically extends up to ~5.0s if Silero VAD sees the caller is still speaking at slice end!
        """
        s1 = self.record_caller_wav(duration=base_slice, fname="rec_a.wav", should_abort_fn=should_abort_fn)
        if not s1:
            return None

        has_sp1, tail_active1 = tail_analyzer_fn(s1)
        if has_sp1 and not tail_active1:
            # Caller already spoke and paused >= 260ms before end of slice 1 -> return immediately!
            return s1

        if not has_sp1:
            # Caller took a breath before answering -> give one 1.15s grace slice
            s2 = self.record_caller_wav(duration=1.15, fname="rec_b.wav", should_abort_fn=should_abort_fn)
            if not s2:
                return s1
            has_sp2, tail_active2 = tail_analyzer_fn(s2)
            if not has_sp2:
                return concat_fn([s1, s2])
            if not tail_active2:
                return concat_fn([s1, s2])
            s3 = self.record_caller_wav(duration=ext_slice, fname="rec_a.wav", should_abort_fn=should_abort_fn)
            return concat_fn([s1, s2, s3] if s3 else [s1, s2])

        # Caller was mid-sentence at 2.1s -> capture continuation slice 2!
        s2 = self.record_caller_wav(duration=ext_slice, fname="rec_b.wav", should_abort_fn=should_abort_fn)
        if not s2:
            return s1
        _, tail_active2 = tail_analyzer_fn(s2)
        if not tail_active2:
            return concat_fn([s1, s2])

        # Long address / turf details -> capture slice 3 (up to ~5.0s total)
        s3 = self.record_caller_wav(duration=ext_slice, fname="rec_a.wav", should_abort_fn=should_abort_fn)
        return concat_fn([s1, s2, s3] if s3 else [s1, s2])
