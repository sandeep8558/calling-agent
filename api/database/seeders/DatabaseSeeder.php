<?php

namespace Database\Seeders;

use App\Models\AiSetting;
use App\Models\Contact;
use App\Models\CrmClient;
use App\Models\Lead;
use App\Models\User;
use App\Support\TurfAgentsProvisioner;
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

        $existingSetting = AiSetting::query()->find(1);

        AiSetting::query()->updateOrCreate(
            ['id' => 1],
            [
                'gemini_api_key' => $existingSetting?->gemini_api_key ?: config('services.gemini.api_key'),
                'gemini_model' => config('services.gemini.model', 'gemini-3.1-flash-lite'),
                'tts_engine' => 'gemini_tts',
                'tts_voice' => 'Aoede',
                'bridge_token' => 'ca_bridge_quectel_ec200u_live_token_2026',
                'auto_answer_inbound' => true,
                'listen_seconds' => 5.0,
                'max_turns' => 10,
                'turf_api_base_url' => 'https://turf.infoleena.com',
                'crm_intake_url' => 'https://crm.infoleena.com/api/webhooks/lead-intake',
                'turf_webhook_key' => 'lits_crm_intake_2026',
                'auto_sync_turf_webhooks' => true,
            ]
        );

        TurfAgentsProvisioner::provision();

        $sandeepContact = Contact::query()->updateOrCreate(
            ['phone' => '9664588677'],
            [
                'name' => 'Sandeep Rathod',
                'email' => 'sandeep198558@gmail.com',
                'company' => 'Dange Sports Turf',
                'tags' => 'Turf Partner, Founder',
                'context_notes' => 'Multi-sport Box Cricket & Football turf partner on turf.infoleena.com.',
                'status' => 'new',
            ]
        );

        Contact::query()->updateOrCreate(
            ['phone' => '9769409405'],
            [
                'name' => 'Leena Adam',
                'email' => 'leenaadam28@gmail.com',
                'company' => 'Leena IT Solutions',
                'tags' => 'Admin, Operations',
                'context_notes' => 'Platform director for turf.infoleena.com.',
                'status' => 'new',
            ]
        );

        Lead::query()->updateOrCreate(
            ['phone' => '9820112233'],
            [
                'name' => 'Rohit Deshmukh',
                'business_name' => 'Skyline Box Cricket Arena',
                'city' => 'Thane',
                'source' => 'Turf Marketing Hub',
                'preferred_language' => 'Marathi (मराठी)',
                'stage' => 'interested',
                'notes' => '2 synthetic Box Cricket courts; interested in 30-day 0% commission trial & ₹999 Founder Offer.',
            ]
        );

        CrmClient::query()->updateOrCreate(
            ['phone' => '9664588677'],
            [
                'contact_id' => $sandeepContact->id,
                'name' => 'Sandeep Rathod',
                'email' => 'sandeep198558@gmail.com',
                'company_name' => 'Dange Sports Turf',
                'city' => 'Mumbai',
                'plan_tier' => '30-Day Free Trial',
                'account_status' => 'active',
                'preferred_language' => 'Auto-Detect (All Indian Languages)',
                'turf_details' => [
                    'sports' => 'Box Cricket, 5v5 Football',
                    'operating_hours' => '6 AM – 12 Midnight',
                    'weekday_price' => '₹1,000',
                    'weekend_price' => '₹1,200',
                ],
                'notes' => 'Flagship onboarded turf venue on turf.infoleena.com.',
                'onboarded_at' => now(),
            ]
        );
    }
}
