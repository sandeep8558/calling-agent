<?php

namespace Tests\Feature;

use App\Models\AiSetting;
use App\Models\CallLog;
use App\Models\User;
use App\Models\VoiceAgent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CallingAgentPlatformTest extends TestCase
{
    use RefreshDatabase;

    public function test_sanctum_api_login_supports_both_email_and_mobile(): void
    {
        $this->seed();

        $emailResp = $this->postJson('/api/login', [
            'login' => 'sandeep198558@gmail.com',
            'password' => 'password',
        ]);
        $emailResp->assertOk()->assertJsonStructure(['token', 'user']);

        $mobileResp = $this->postJson('/api/login', [
            'login' => '9769409405',
            'password' => 'password',
        ]);
        $mobileResp->assertOk()->assertJsonPath('user.email', 'leenaadam28@gmail.com');
    }

    public function test_hardware_bridge_dequeues_outbound_call_and_records_transcript_turns(): void
    {
        $this->seed();

        $user = User::where('mobile', '9664588677')->firstOrFail();
        $setting = AiSetting::current();
        $agent = VoiceAgent::firstOrFail();

        $call = CallLog::create([
            'voice_agent_id' => $agent->id,
            'initiated_by' => $user->id,
            'direction' => 'outbound',
            'phone_number' => '9664588677',
            'contact_name' => 'Sandeep Rathod',
            'status' => 'queued',
        ]);

        $hb = $this->withHeaders(['X-Bridge-Token' => $setting->bridge_token])
            ->postJson('/api/bridge/heartbeat', [
                'modem_connected' => true,
                'device_name' => '7Semi Quectel EC200U-CN',
                'firmware' => 'EC200UCNAAR03A03M08',
                'sim_number' => '918080324209',
                'carrier' => 'IND-JIO',
                'signal_csq' => 24,
                'volte_ready' => true,
            ]);

        $hb->assertOk()
            ->assertJsonPath('next_outbound_call.id', $call->id)
            ->assertJsonPath('next_outbound_call.phone_number', '9664588677');

        $eventResp = $this->withHeaders(['X-Bridge-Token' => $setting->bridge_token])
            ->postJson("/api/bridge/calls/{$call->id}/event", [
                'status' => 'in_progress',
                'answered' => true,
                'turn' => [
                    'role' => 'agent',
                    'content' => 'Namaste Sandeep!',
                    'latency_ms' => 1120,
                ],
            ]);

        $eventResp->assertOk()->assertJsonPath('should_hangup', false);
        $this->assertDatabaseHas('call_messages', [
            'call_log_id' => $call->id,
            'role' => 'agent',
            'content' => 'Namaste Sandeep!',
        ]);
    }

    public function test_all_dashboard_views_render_for_authenticated_user(): void
    {
        $this->seed();
        $user = User::firstOrFail();

        foreach (['/dashboard', '/turf-workflows', '/agents', '/contacts', '/calls', '/studio', '/settings', '/git-info'] as $uri) {
            $this->actingAs($user)->get($uri)->assertOk();
        }
    }

    public function test_turf_infoleena_onboarding_marketing_and_inbound_resolution_workflows(): void
    {
        Http::fake([
            'https://turf.infoleena.com/*' => Http::response(['ok' => true, 'has_session' => true, 'status' => 'active', 'step' => 'pricing'], 200),
            'https://crm.infoleena.com/*' => Http::response(['ok' => true], 200),
        ]);

        $this->seed();
        $setting = AiSetting::current();

        $this->assertDatabaseHas('voice_agents', ['workflow_type' => 'onboarding']);
        $this->assertDatabaseHas('voice_agents', ['workflow_type' => 'marketing']);
        $this->assertDatabaseHas('voice_agents', ['workflow_type' => 'resolution']);

        // Inbound call routes automatically to Inbound Resolution Desk agent
        $inbound = $this->withHeaders(['X-Bridge-Token' => $setting->bridge_token])
            ->postJson('/api/bridge/calls/inbound', [
                'phone_number' => '9876543210',
            ]);

        $inbound->assertOk()
            ->assertJsonPath('call.workflow_type', 'resolution');

        $callId = $inbound->json('call.id');

        // Turn extraction merges structured resolution ticket data and flags escalation
        $this->withHeaders(['X-Bridge-Token' => $setting->bridge_token])
            ->postJson("/api/bridge/calls/{$callId}/event", [
                'status' => 'completed',
                'duration_seconds' => 42,
                'outcome' => 'completed',
                'summary' => 'Player payment deducted without booking ID; escalated for UTR check.',
                'extracted_data' => [
                    'caller_type' => 'player',
                    'issue_category' => 'payment_refund',
                    'booking_reference' => 'UTR998877',
                    'needs_escalation' => true,
                ],
            ])->assertOk();

        $call = CallLog::findOrFail($callId);
        $this->assertTrue($call->escalation_required);
        $this->assertSame('payment_refund', $call->extracted_data['issue_category']);
        $this->assertTrue($call->crm_synced);
    }

    public function test_pan_india_languages_catalog_and_per_call_language_override(): void
    {
        $this->seed();
        $languages = \App\Support\IndianLanguages::all();
        $this->assertGreaterThanOrEqual(25, count($languages));
        $this->assertArrayHasKey('Marathi (मराठी)', $languages);
        $this->assertArrayHasKey('Tamil (தமிழ்)', $languages);
        $this->assertArrayHasKey('Gujarati (गुजराती)', $languages);
        $this->assertArrayHasKey('Bengali (বাংলা)', $languages);
        $this->assertArrayHasKey('Telugu (తెలుగు)', $languages);

        $user = User::where('mobile', '9664588677')->firstOrFail();
        $setting = AiSetting::current();

        $resp = $this->actingAs($user, 'sanctum')->postJson('/api/calls', [
            'phone_number' => '9664588677',
            'contact_name' => 'Sandeep Rathod',
            'language' => 'Marathi (मराठी)',
        ]);
        $resp->assertCreated()->assertJsonPath('call.language', 'Marathi (मराठी)');

        $hb = $this->withHeaders(['X-Bridge-Token' => $setting->bridge_token])
            ->postJson('/api/bridge/heartbeat', ['modem_connected' => true]);

        $hb->assertOk()->assertJsonPath('next_outbound_call.language', 'Marathi (मराठी)');
    }
}
