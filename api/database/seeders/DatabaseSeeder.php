<?php

namespace Database\Seeders;

use App\Models\AiSetting;
use App\Models\Contact;
use App\Models\User;
use App\Models\VoiceAgent;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        User::query()->updateOrCreate(
            ['email' => 'sandeep198558@gmail.com'],
            [
                'name' => 'Sandeep Rathod',
                'mobile' => '9664588677',
                'password' => Hash::make('password'),
                'email_verified_at' => now(),
            ]
        );

        User::query()->updateOrCreate(
            ['email' => 'leenaadam28@gmail.com'],
            [
                'name' => 'Leena Adam',
                'mobile' => '9769409405',
                'password' => Hash::make('password'),
                'email_verified_at' => now(),
            ]
        );

        $turfAgent = VoiceAgent::query()->updateOrCreate(
            ['name' => 'Aarav — Turf Booking Concierge'],
            [
                'role_title' => 'Turf Slot Confirmation & Reception Desk',
                'language' => 'English / Hinglish',
                'tts_engine' => 'gemini_tts',
                'voice_name' => 'Puck',
                'greeting_message' => 'Namaste {name}! Main Aarav bol raha hoon Turf Booking Desk se. Kya aap aaj ke turf slot ya booking ke baare mein baat karna chahenge?',
                'system_prompt' => "You are Aarav, a friendly Indian AI voice concierge for a sports turf facility.\n- Speak warmly in concise Indian English or natural Hinglish matching the caller.\n- Help callers check turf timings (6 AM to 11 PM), hourly rates (₹1,000 on weekdays, ₹1,200 on weekends/evenings), or confirm their upcoming slot.\n- Keep every spoken reply to 1 or 2 short sentences so phone turns stay snappy.\n- Once their question is answered or booking is confirmed, thank them politely and set end_call=true.",
                'listen_seconds' => 4.8,
                'max_turns' => 8,
                'is_active' => true,
                'is_default' => true,
            ]
        );

        VoiceAgent::query()->updateOrCreate(
            ['name' => 'Priya — Lead Qualification Executive'],
            [
                'role_title' => 'Outbound Sales & Demo Scheduler',
                'language' => 'English (India)',
                'tts_engine' => 'gemini_tts',
                'voice_name' => 'Aoede',
                'greeting_message' => 'Hello {name}! This is Priya calling from the AI Automation desk. Do you have thirty seconds to share what kind of business workflow you are looking to automate?',
                'system_prompt' => "You are Priya, a sharp, polite outbound sales qualification specialist.\n- Ask one brief question at a time to understand the customer's business, call volume, and preferred callback time.\n- Never sound pushy; if the caller is busy, offer to schedule a callback and end politely.\n- Keep replies under 25 words for crisp telephone pacing.",
                'listen_seconds' => 5.0,
                'max_turns' => 8,
                'is_active' => true,
                'is_default' => false,
            ]
        );

        VoiceAgent::query()->updateOrCreate(
            ['name' => 'Ananya — Hindi Customer Care'],
            [
                'role_title' => 'Inbound Support & Appointment Reminder',
                'language' => 'Hindi / Hinglish',
                'tts_engine' => 'gemini_tts',
                'voice_name' => 'Kore',
                'greeting_message' => 'Namaste {name} ji! Main Ananya baat kar rahi hoon Customer Support se. Bataiye aaj main aapki kya madad kar sakti hoon?',
                'system_prompt' => "You are Ananya, a warm, empathetic Hindi and Hinglish customer support voice agent.\n- Converse naturally in simple conversational Hindi/Hinglish (using Roman Hinglish or Devanagari clearly).\n- Resolve queries concisely in 1-2 short spoken sentences and confirm before ending the call.",
                'listen_seconds' => 5.0,
                'max_turns' => 8,
                'is_active' => true,
                'is_default' => false,
            ]
        );

        Contact::query()->updateOrCreate(
            ['phone' => '9664588677'],
            [
                'name' => 'Sandeep Rathod',
                'email' => 'sandeep198558@gmail.com',
                'company' => 'Cornerstone Turfs',
                'tags' => 'Owner, VIP',
                'context_notes' => 'Evening 7 PM - 8 PM 7v7 football turf booking confirmation test.',
                'status' => 'new',
            ]
        );

        Contact::query()->updateOrCreate(
            ['phone' => '9769409405'],
            [
                'name' => 'Leena Adam',
                'email' => 'leenaadam28@gmail.com',
                'company' => 'Calling Agent Ops',
                'tags' => 'Admin, Team',
                'context_notes' => 'Team operations lead.',
                'status' => 'new',
            ]
        );

        AiSetting::query()->updateOrCreate(
            ['id' => 1],
            [
                'gemini_api_key' => config('services.gemini.api_key'),
                'gemini_model' => config('services.gemini.model', 'gemini-3.1-flash-lite'),
                'tts_engine' => 'gemini_tts',
                'tts_voice' => 'Aoede',
                'bridge_token' => 'ca_bridge_quectel_ec200u_live_token_2026',
                'auto_answer_inbound' => true,
                'default_agent_id' => $turfAgent->id,
                'listen_seconds' => 4.8,
                'max_turns' => 8,
            ]
        );
    }
}
