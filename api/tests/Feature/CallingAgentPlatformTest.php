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

        foreach (['/dashboard', '/tasks', '/turf-workflows', '/agents', '/contacts', '/leads', '/clients', '/calls', '/studio', '/settings', '/git-info'] as $uri) {
            $this->actingAs($user)->get($uri)->assertOk();
        }
    }

    public function test_autonomous_ai_task_plans_executes_calls_and_generates_handover_report(): void
    {
        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::sequence()
                ->push([
                    'candidates' => [[
                        'content' => ['parts' => [[
                            'text' => json_encode([
                                'title' => 'Onboard Dange Sports Turf',
                                'workflow_type' => 'onboarding',
                                'strategy_summary' => 'Call Sandeep to collect Box Cricket rates and send WhatsApp bot.',
                                'steps' => ['Dial Sandeep', 'Collect weekday/weekend pricing', 'Send WA bot', 'Deliver report'],
                                'custom_greeting' => 'Namaste {name}! Calling from turf.infoleena.com to onboard your turf.',
                                'custom_system_prompt' => 'Collect turf name, sports, and hourly rates in caller language.',
                                'targets' => [
                                    ['name' => 'Sandeep Rathod', 'phone' => '9664588677', 'language' => 'Auto-Detect (All Indian Languages)', 'context' => 'Thane turf'],
                                ],
                            ]),
                        ]]],
                    ]],
                ], 200)
                ->push([
                    'candidates' => [[
                        'content' => ['parts' => [[
                            'text' => json_encode([
                                'executive_summary' => 'Successfully onboarded Dange Sports Turf with ₹1,000 weekday and ₹1,200 weekend rates.',
                                'key_highlights' => ['Owner confirmed 2 Box Cricket courts', 'WhatsApp Onboarding Bot triggered'],
                                'recommended_next_actions' => ['Approve turf photos once uploaded on WhatsApp'],
                                'recipient_takeaways' => [
                                    ['phone' => '9664588677', 'key_findings' => 'Confirmed ₹1,000/hr weekday, ₹1,200/hr weekend.'],
                                ],
                            ]),
                        ]]],
                    ]],
                ], 200),
            'https://turf.infoleena.com/*' => Http::response(['ok' => true, 'session_id' => 7], 200),
            'https://crm.infoleena.com/*' => Http::response(['ok' => true], 200),
        ]);

        $this->seed();
        $user = User::where('mobile', '9664588677')->firstOrFail();
        $setting = AiSetting::current();
        $planner = app(\App\Services\AiTaskPlannerService::class);

        $task = $planner->createPlan(
            taskPrompt: 'Call Sandeep Rathod (9664588677) to onboard his Box Cricket turf and hand over report.',
            userId: $user->id
        );
        $this->assertSame('planned', $task->status);
        $this->assertSame(1, $task->total_calls);

        $task = $planner->executeTask($task);
        $this->assertSame('executing', $task->status);

        // Hardware bridge dequeues call with task's custom greeting
        $hb = $this->withHeaders(['X-Bridge-Token' => $setting->bridge_token])
            ->postJson('/api/bridge/heartbeat', ['modem_connected' => true]);

        $hb->assertOk()
            ->assertJsonPath('next_outbound_call.ai_task_id', $task->id)
            ->assertJsonPath('next_outbound_call.agent.greeting_message', 'Namaste {name}! Calling from turf.infoleena.com to onboard your turf.');

        $callId = $hb->json('next_outbound_call.id');

        // Completing the call automatically generates the Executive Handover Report on the task!
        $this->withHeaders(['X-Bridge-Token' => $setting->bridge_token])
            ->postJson("/api/bridge/calls/{$callId}/event", [
                'status' => 'completed',
                'answered' => true,
                'duration_seconds' => 55,
                'outcome' => 'interested',
                'summary' => 'Collected rates and sent WhatsApp invite.',
                'extracted_data' => [
                    'owner_name' => 'Sandeep Rathod',
                    'turf_name' => 'Dange Sports Turf',
                    'weekday_price' => '₹1000',
                    'weekend_price' => '₹1200',
                    'send_whatsapp_invite' => true,
                ],
                'turn' => [
                    'role' => 'caller',
                    'content' => 'Weekday 1000 aur weekend 1200 hai, WhatsApp bhej do.',
                    'latency_ms' => 0,
                ],
            ])->assertOk();

        $task->refresh();
        $this->assertSame('completed', $task->status);
        $this->assertNotEmpty($task->report_json);
        $this->assertStringContainsString('Dange Sports Turf', $task->report_json['executive_summary']);
    }

    public function test_multiple_google_accounts_can_connect_and_sync_google_contacts(): void
    {
        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::sequence()
                ->push(['access_token' => 'tok_acc_1', 'refresh_token' => 'ref_acc_1', 'expires_in' => 3600], 200)
                ->push(['access_token' => 'tok_acc_2', 'refresh_token' => 'ref_acc_2', 'expires_in' => 3600], 200),
            'https://openidconnect.googleapis.com/v1/userinfo' => Http::sequence()
                ->push(['sub' => 'g_101', 'email' => 'sandeep.personal@gmail.com', 'name' => 'Sandeep Personal'], 200)
                ->push(['sub' => 'g_202', 'email' => 'sales@infoleena.com', 'name' => 'Infoleena Sales'], 200),
            'https://people.googleapis.com/v1/contactGroups*' => Http::response([
                'contactGroups' => [
                    ['resourceName' => 'contactGroups/g1', 'groupType' => 'USER_CONTACT_GROUP', 'formattedName' => 'Turf Leads'],
                ],
            ], 200),
            'https://people.googleapis.com/v1/people/me/connections*' => Http::sequence()
                ->push([
                    'connections' => [
                        [
                            'resourceName' => 'people/c1',
                            'names' => [['displayName' => 'Vikram Deshmukh']],
                            'phoneNumbers' => [['canonicalForm' => '+919820112233']],
                            'organizations' => [['name' => 'Thane Arena']],
                            'memberships' => [['contactGroupMembership' => ['contactGroupResourceName' => 'contactGroups/g1']]],
                        ],
                    ],
                    'nextSyncToken' => 'sync_tok_1',
                ], 200)
                ->push([
                    'connections' => [
                        [
                            'resourceName' => 'people/c2',
                            'names' => [['displayName' => 'Kiran Joshi']],
                            'phoneNumbers' => [['value' => '09819445566']],
                            'emailAddresses' => [['value' => 'kiran@turf.in']],
                        ],
                    ],
                    'nextSyncToken' => 'sync_tok_2',
                ], 200),
            'https://generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => ['parts' => [[
                        'text' => json_encode([
                            'title' => 'Call Sales Google Contacts',
                            'workflow_type' => 'marketing',
                            'targets' => [],
                        ]),
                    ]]],
                ]],
            ], 200),
        ]);

        $this->seed();
        $user = User::where('mobile', '9664588677')->firstOrFail();
        AiSetting::current()->update([
            'google_client_id' => 'test-client-id.apps.googleusercontent.com',
            'google_client_secret' => 'GOCSPX-test-secret',
        ]);

        // Account #1 OAuth Redirect & Callback
        $redir1 = $this->actingAs($user)->get('/google-contacts/connect?label=Personal');
        $redir1->assertRedirect();
        $this->assertStringContainsString('select_account', (string) $redir1->headers->get('Location'));
        $state1 = session('google_oauth_state');

        $this->actingAs($user)
            ->get("/google-contacts/callback?code=code_1&state={$state1}")
            ->assertRedirect(route('contacts'));

        // Account #2 OAuth Redirect & Callback
        $this->actingAs($user)->get('/google-contacts/connect?label=Work');
        $state2 = session('google_oauth_state');

        $this->actingAs($user)
            ->get("/google-contacts/callback?code=code_2&state={$state2}")
            ->assertRedirect(route('contacts'));

        $this->assertSame(2, \App\Models\GoogleAccount::where('user_id', $user->id)->count());
        $this->assertDatabaseHas('contacts', ['name' => 'Vikram Deshmukh', 'phone' => '9820112233']);
        $this->assertDatabaseHas('contacts', ['name' => 'Kiran Joshi', 'phone' => '9819445566']);

        $workAcc = \App\Models\GoogleAccount::where('email', 'sales@infoleena.com')->firstOrFail();
        $this->assertSame('Work', $workAcc->account_label);
        $this->assertSame(1, $workAcc->contacts_count);

        // AI Task Planner can directly target contacts from a specific connected Google Account
        $task = app(\App\Services\AiTaskPlannerService::class)->createPlan(
            taskPrompt: 'Call all leads from my Work Google account to pitch our 30-day free trial.',
            userId: $user->id,
            selectedGoogleAccountIds: [$workAcc->id]
        );
        $this->assertSame(1, $task->total_calls);
        $this->assertSame('9819445566', $task->plan_json['targets'][0]['phone']);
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

    public function test_separate_contacts_leads_and_crm_clients_lifecycle_and_post_call_sync(): void
    {
        Http::fake([
            'https://turf.infoleena.com/*' => Http::response(['ok' => true, 'session_id' => 11], 200),
            'https://crm.infoleena.com/*' => Http::response(['ok' => true], 200),
            'https://generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => ['parts' => [[
                        'text' => json_encode([
                            'title' => 'Follow up on Sales Leads',
                            'workflow_type' => 'marketing',
                            'targets' => [],
                        ]),
                    ]]],
                ]],
            ], 200),
        ]);

        $this->seed();
        $user = User::where('mobile', '9664588677')->firstOrFail();
        $setting = AiSetting::current();

        // 1. Create a pure Contact, promote to Lead, then convert Lead -> CRM Client
        $contact = \App\Models\Contact::create([
            'name' => 'Ajay Kulkarni',
            'phone' => '9833001122',
            'company' => 'Kalyan Turf Club',
            'preferred_language' => 'Marathi (मराठी)',
            'context_notes' => 'Has 3 box cricket pitches in Kalyan.',
        ]);

        \Livewire\Livewire::actingAs($user)
            ->test(\App\Livewire\ContactsManager::class)
            ->call('promoteToLead', $contact->id);

        $lead = \App\Models\Lead::where('phone', '9833001122')->firstOrFail();
        $this->assertSame($contact->id, $lead->contact_id);
        $this->assertSame('Kalyan Turf Club', $lead->business_name);
        $this->assertSame('new', $lead->stage);

        \Livewire\Livewire::actingAs($user)
            ->test(\App\Livewire\LeadsManager::class)
            ->call('convertLeadToClient', $lead->id);

        $lead->refresh();
        $this->assertSame('converted', $lead->stage);
        $this->assertNotNull($lead->converted_client_id);

        $client = \App\Models\CrmClient::findOrFail($lead->converted_client_id);
        $this->assertSame('Kalyan Turf Club', $client->company_name);
        $this->assertSame('30-Day Free Trial', $client->plan_tier);

        // 2. Post-call sync from BridgeController creates/updates Lead on marketing call and CrmClient on onboarding call
        $marketingAgent = VoiceAgent::where('workflow_type', 'marketing')->firstOrFail();
        $mktCall = CallLog::create([
            'voice_agent_id' => $marketingAgent->id,
            'direction' => 'outbound',
            'workflow_type' => 'marketing',
            'phone_number' => '9811223344',
            'contact_name' => 'Nikhil Patil',
            'status' => 'in_progress',
        ]);

        $this->withHeaders(['X-Bridge-Token' => $setting->bridge_token])
            ->postJson("/api/bridge/calls/{$mktCall->id}/event", [
                'status' => 'completed',
                'answered' => true,
                'duration_seconds' => 38,
                'outcome' => 'interested',
                'summary' => 'Interested in 30-day free trial for Navi Mumbai arena.',
                'extracted_data' => [
                    'owner_name' => 'Nikhil Patil',
                    'turf_name' => 'Nerul Kickoff Turf',
                    'city' => 'Navi Mumbai',
                ],
            ])->assertOk();

        $this->assertDatabaseHas('leads', [
            'phone' => '9811223344',
            'business_name' => 'Nerul Kickoff Turf',
            'stage' => 'interested',
        ]);

        // 3. AI Task Planner can target specific Leads and CRM Clients directly
        $newLead = \App\Models\Lead::where('phone', '9811223344')->firstOrFail();
        $planner = app(\App\Services\AiTaskPlannerService::class);
        $task = $planner->createPlan(
            taskPrompt: 'Call selected leads and active clients to share weekend tournament feature update.',
            userId: $user->id,
            selectedLeadIds: [$newLead->id],
            selectedClientIds: [$client->id]
        );
        $this->assertSame(2, $task->total_calls);

        $executed = $planner->executeTask($task);
        $this->assertDatabaseHas('call_logs', [
            'ai_task_id' => $executed->id,
            'lead_id' => $newLead->id,
            'phone_number' => '9811223344',
        ]);
        $this->assertDatabaseHas('call_logs', [
            'ai_task_id' => $executed->id,
            'crm_client_id' => $client->id,
            'phone_number' => '9833001122',
        ]);
    }

    public function test_infoleena_crm_syncs_remote_clients_and_logs_completed_voice_calls(): void
    {
        Http::fake([
            'https://crm.infoleena.com/api/login' => Http::response([
                'status' => true,
                'token' => 'crm_sanctum_tok_live',
            ], 200),
            'https://crm.infoleena.com/api/clients/23/communications' => Http::response([
                'status' => true,
                'client_scores' => [
                    'interest_rating' => 9,
                    'conversion_score' => 8,
                    'conversion_band' => 'Hot',
                ],
            ], 201),
            'https://crm.infoleena.com/api/clients*' => Http::response([
                'status' => true,
                'clients' => [
                    'current_page' => 1,
                    'last_page' => 1,
                    'total' => 2,
                    'data' => [
                        [
                            'id' => 23,
                            'name' => 'AURA - BY : JIVAN JYOTI',
                            'company' => null,
                            'mobile' => '6378265741',
                            'whatsapp_number' => '6378265741',
                            'city' => 'Ghatol',
                            'interest_rating' => 8,
                            'conversion_score' => 6,
                            'conversion_band' => 'Warm',
                            'notes' => 'Owns sports turf venue',
                            'categories' => [['name' => 'Turf Booking']],
                            'status' => ['name' => 'New', 'slug' => 'new', 'segment_type' => 'open'],
                            'source' => ['name' => 'Facebook Lead Ads'],
                        ],
                        [
                            'id' => 21,
                            'name' => 'Swapnil Rawool Cricket Academy Center 2',
                            'company' => 'Swapnil Rawool Cricket Academy Center 2',
                            'mobile' => '09922604703',
                            'interest_rating' => 0,
                            'conversion_score' => 0,
                            'conversion_band' => 'Cold',
                            'categories' => [['name' => 'Turf Booking']],
                            'status' => ['name' => 'New', 'slug' => 'new', 'segment_type' => 'open'],
                            'source' => ['name' => 'Google Maps'],
                        ],
                    ],
                ],
            ], 200),
            'https://turf.infoleena.com/*' => Http::response(['ok' => true], 200),
        ]);

        $this->seed();
        $setting = AiSetting::current();

        $crmService = app(\App\Services\InfoleenaCrmService::class);
        $crmService->authenticate('sandeep198558@gmail.com', 'password');
        $stats = $crmService->syncClients(removeLocalUnsynced: true);

        $this->assertSame(2, $stats['total_remote']);
        $this->assertSame(2, \App\Models\CrmClient::count());
        $this->assertDatabaseHas('crm_clients', [
            'external_crm_id' => 23,
            'phone' => '6378265741',
            'crm_source' => 'Facebook Lead Ads',
            'conversion_band' => 'Warm',
        ]);
        // Leading 0 normalized to clean 10-digit Indian mobile for VoLTE modem dialing
        $this->assertDatabaseHas('crm_clients', [
            'external_crm_id' => 21,
            'phone' => '9922604703',
            'crm_source' => 'Google Maps',
        ]);

        // Completing a voice call with CRM client #23 logs communication & updates Hot rating
        $aura = \App\Models\CrmClient::where('external_crm_id', 23)->firstOrFail();
        $agent = VoiceAgent::where('workflow_type', 'onboarding')->firstOrFail();
        $call = CallLog::create([
            'voice_agent_id' => $agent->id,
            'crm_client_id' => $aura->id,
            'direction' => 'outbound',
            'workflow_type' => 'onboarding',
            'phone_number' => '6378265741',
            'contact_name' => $aura->name,
            'status' => 'in_progress',
        ]);

        $this->withHeaders(['X-Bridge-Token' => $setting->bridge_token])
            ->postJson("/api/bridge/calls/{$call->id}/event", [
                'status' => 'completed',
                'answered' => true,
                'duration_seconds' => 47,
                'outcome' => 'interested',
                'summary' => 'Confirmed turf onboarding interest.',
            ])->assertOk();

        $aura->refresh();
        $this->assertSame('Hot', $aura->conversion_band);
        $this->assertSame(9, $aura->interest_rating);
        $this->assertTrue($call->fresh()->crm_synced);
    }
}
