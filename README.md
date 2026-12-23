# Calling Agent — Autonomous AI 4G Voice Calling Platform

End-to-end AI Voice Calling Agent combining a **Laravel + Livewire + Sanctum Web Platform (`api/`)** with a **Python USB 4G VoLTE Hardware Voice Worker (`voice-worker/`)** for **Quectel EC200U-CN** (Jio / Airtel 4G VoLTE) and **Gemini Multimodal Voice AI**.

## Architecture

- **`api/` (Laravel 13 + Livewire + Sanctum + MySQL)**
  - Dual authentication via **Email or Mobile Number** (Web + Sanctum REST API)
  - **Command Center**: Quick AI outbound dialer, live streaming call status & transcript feed, 4G modem signal telemetry, and Git self-updater console
  - **AI Voice Agents**: Manage personas, system prompts, greetings (`{name}`), languages (`English`, `Hindi`, `Hinglish`), and Gemini Neural TTS voices (`Aoede`, `Kore`, `Puck`, `Charon`, macOS `Rishi` / `Lekha`)
  - **Contacts & Leads CRM**: Context notes injected into Gemini prompt memory, bulk CSV paste, and one-click AI dialing
  - **Call Logs & Recordings**: Stitched two-way `.wav` call playback and full turn-by-turn transcripts
  - **Browser Mic Studio**: Test any AI Voice Agent directly through your browser microphone or text chat without SIM hardware

- **`voice-worker/` (Python + `pyusb` + Gemini Multimodal + Neural TTS)**
  - Direct user-space USB driver for `7Semi Quectel EC200U-CN` (`VID 0x2C7C`, `PID 0x0901`) — works natively on macOS and Linux without custom kernel drivers
  - Outbound dialing (`ATD`) & Inbound auto-answer (`ATA`) over 4G VoLTE (`IMS`), zero SIM mobile data usage
  - Connects outward over HTTP/HTTPS to `api/` so the website works both locally and when hosted on a live production domain

## Quick Start

### 1. Start Laravel Web Platform
```bash
cd api
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate --seed
php artisan storage:link
npm install && npm run build
php artisan serve
```

### 2. Start USB 4G Voice Worker
```bash
cd voice-worker
pip3 install -r requirements.txt
cp .env.example .env
# Set API_BASE_URL, BRIDGE_TOKEN (from /settings), and GEMINI_API_KEY
python3 worker.py
```
