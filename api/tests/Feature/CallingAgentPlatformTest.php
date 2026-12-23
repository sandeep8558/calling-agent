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

        foreach (['/dashboard', '/tasks', '/turf-workflows', '/agents', '/contacts', '/clients', '/calls', '/studio', '/settings', '/git-info'] as $uri) {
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

    public function test_separate_contacts_and_zero_storage_live_crm_clients_lifecycle(): void
    {
        Http::fake([
            'https://crm.infoleena.com/api/clients/check-duplicate' => Http::response([
                'status' => true,
                'duplicate' => false,
                'client' => null,
            ], 200),
            'https://crm.infoleena.com/api/webhooks/lead-intake' => Http::response([
                'status' => 'LEAD_INGESTED',
                'client_id' => 26,
            ], 201),
            'https://crm.infoleena.com/api/clients*' => Http::response([
                'status' => true,
                'clients' => [
                    'current_page' => 1,
                    'last_page' => 1,
                    'total' => 1,
                    'data' => [[
                        'id' => 26,
                        'name' => 'Ajay Kulkarni',
                        'company' => 'Kalyan Turf Club',
                        'mobile' => '9833001122',
                        'city' => 'Kalyan',
                        'interest_rating' => 7,
                        'conversion_score' => 6,
                        'conversion_band' => 'Warm',
                        'notes' => 'Has 3 box cricket pitches in Kalyan.',
                        'categories' => [['name' => 'Turf Booking']],
                        'status' => ['id' => 1, 'name' => 'New'],
                        'source' => ['id' => 9, 'name' => 'TurfBooking Platform'],
                    ]],
                ],
            ], 200),
            'https://turf.infoleena.com/*' => Http::response(['ok' => true, 'session_id' => 11], 200),
            'https://generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => ['parts' => [[
                        'text' => json_encode([
                            'title' => 'Follow up on Live CRM Clients',
                            'workflow_type' => 'marketing',
                            'targets' => [],
                        ]),
                    ]]],
                ]],
            ], 200),
        ]);

        $this->seed();
        $this->assertFalse(\Illuminate\Support\Facades\Schema::hasTable('crm_clients'));
        $this->assertFalse(\Illuminate\Support\Facades\Schema::hasTable('leads'));

        $user = User::where('mobile', '9664588677')->firstOrFail();
        $setting = AiSetting::current();
        $setting->update([
            'crm_base_url' => 'https://crm.infoleena.com',
            'crm_api_token' => 'crm_live_tok',
        ]);

        // 1. Create a Contact in Google/Phonebook directory and push directly to crm.infoleena.com (zero local duplication!)
        $contact = \App\Models\Contact::create([
            'name' => 'Ajay Kulkarni',
            'phone' => '9833001122',
            'company' => 'Kalyan Turf Club',
            'preferred_language' => 'Marathi (मराठी)',
            'context_notes' => 'Has 3 box cricket pitches in Kalyan.',
        ]);

        \Livewire\Livewire::actingAs($user)
            ->test(\App\Livewire\ContactsManager::class)
            ->call('promoteToClient', $contact->id);

        $this->assertSame(26, $contact->fresh()->crm_client_id);

        // 2. Post-call sync from BridgeController pushes new outbound marketing prospect straight to crm.infoleena.com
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

        $this->assertTrue($mktCall->fresh()->crm_synced);
        $this->assertSame(26, $mktCall->fresh()->crm_client_id);

        // 3. AI Task Planner targets Contacts and LIVE crm.infoleena.com Clients directly
        $planner = app(\App\Services\AiTaskPlannerService::class);
        $task = $planner->createPlan(
            taskPrompt: 'Call selected live CRM clients.',
            userId: $user->id,
            selectedClientIds: [26]
        );
        $this->assertSame(1, $task->total_calls);

        $executed = $planner->executeTask($task);
        $this->assertDatabaseHas('call_logs', [
            'ai_task_id' => $executed->id,
            'crm_client_id' => 26,
            'phone_number' => '9833001122',
        ]);
    }

    public function test_ai_agent_reschedules_call_in_live_crm_and_auto_dials_at_rescheduled_time(): void
    {
        $rescheduledIst = now('Asia/Kolkata')->addHours(3)->setSecond(0);
        $rescheduledStr = $rescheduledIst->format('Y-m-d H:i:s');

        Http::fake([
            'https://crm.infoleena.com/api/follow-ups/today' => Http::response([
                'status' => true,
                'today_count' => 0,
                'overdue_count' => 0,
                'today' => [],
                'overdue' => [],
            ], 200),
            'https://crm.infoleena.com/api/clients/23/communications' => Http::response([
                'status' => true,
                'communication' => ['id' => 91],
                'follow_up' => ['id' => 55, 'client_id' => 23, 'due_at' => $rescheduledIst->toIso8601String()],
                'client_scores' => [
                    'interest_rating' => 8,
                    'conversion_score' => 6,
                    'conversion_band' => 'Warm',
                ],
            ], 201),
            'https://turf.infoleena.com/*' => Http::response(['ok' => true], 200),
        ]);

        $this->seed();
        $setting = AiSetting::current();
        $setting->update([
            'crm_base_url' => 'https://crm.infoleena.com',
            'crm_api_token' => 'crm_sanctum_tok_live',
        ]);

        $agent = VoiceAgent::where('workflow_type', 'onboarding')->firstOrFail();
        $initialCall = CallLog::create([
            'voice_agent_id' => $agent->id,
            'crm_client_id' => 23,
            'direction' => 'outbound',
            'workflow_type' => 'onboarding',
            'phone_number' => '6378265741',
            'contact_name' => 'AURA - BY : JIVAN JYOTI',
            'status' => 'in_progress',
        ]);

        // Caller asks the AI agent to call back in 3 hours!
        $this->withHeaders(['X-Bridge-Token' => $setting->bridge_token])
            ->postJson("/api/bridge/calls/{$initialCall->id}/event", [
                'status' => 'completed',
                'answered' => true,
                'duration_seconds' => 28,
                'outcome' => 'callback_requested',
                'summary' => 'Owner is in a match right now and asked to call back in 3 hours.',
                'extracted_data' => [
                    'reschedule_at' => $rescheduledStr,
                    'reschedule_reason' => 'Owner in match, requested callback in 3 hours',
                ],
            ])->assertOk();

        // Verify a new scheduled callback was armed and linked to CRM follow-up #55!
        $scheduledCall = CallLog::where('status', 'scheduled')
            ->where('crm_client_id', 23)
            ->where('crm_followup_id', 55)
            ->firstOrFail();

        $this->assertSame('6378265741', $scheduledCall->phone_number);

        // Before the rescheduled time arrives, heartbeat does NOT dial the call early
        $hbEarly = $this->withHeaders(['X-Bridge-Token' => $setting->bridge_token])
            ->postJson('/api/bridge/heartbeat', ['modem_connected' => true]);
        $hbEarly->assertOk()->assertJsonPath('next_outbound_call', null);

        // Travel forward to the exact rescheduled time -> heartbeat automatically dispatches the callback!
        $this->travelTo($rescheduledIst->copy()->addSeconds(5));

        $hbDue = $this->withHeaders(['X-Bridge-Token' => $setting->bridge_token])
            ->postJson('/api/bridge/heartbeat', ['modem_connected' => true]);

        $hbDue->assertOk()
            ->assertJsonPath('next_outbound_call.id', $scheduledCall->id)
            ->assertJsonPath('next_outbound_call.phone_number', '6378265741');
    }

    public function test_crm_clients_page_renders_today_overdue_upcoming_and_completed_followup_tabs(): void
    {
        Http::fake([
            'https://crm.infoleena.com/api/follow-ups*' => function (\Illuminate\Http\Client\Request $req) {
                if ($req->method() === 'POST' && str_contains($req->url(), '/reschedule')) {
                    return Http::response([
                        'status' => true,
                        'follow_up' => ['id' => 99, 'client_id' => 3, 'purpose' => 'Rescheduled CRM Follow-up Call'],
                    ], 200);
                }
                if ($req->method() === 'POST' && str_contains($req->url(), '/complete')) {
                    return Http::response(['status' => true], 200);
                }

                parse_str((string) parse_url($req->url(), PHP_URL_QUERY), $q);
                $sc = $q['scope'] ?? 'today';
                $totals = ['today' => 2, 'overdue' => 16, 'upcoming' => 1, 'completed' => 4];

                return Http::response([
                    'status' => true,
                    'follow_ups' => [
                        'total' => $totals[$sc] ?? 0,
                        'data' => [
                            [
                                'id' => 15,
                                'client_id' => 3,
                                'channel' => 'call',
                                'purpose' => "Follow-up item ({$sc})",
                                'status' => $sc === 'completed' ? 'done' : 'pending',
                                'due_at' => now()->toIso8601String(),
                                'completed_at' => $sc === 'completed' ? now()->toIso8601String() : null,
                                'client' => ['id' => 3, 'name' => 'Mirza Turf', 'mobile' => '9594781364'],
                            ],
                        ],
                    ],
                ], 200);
            },
            'https://crm.infoleena.com/api/clients*' => Http::response([
                'status' => true,
                'clients' => ['total' => 21, 'data' => []],
            ], 200),
            'https://crm.infoleena.com/api/*' => Http::response(['status' => true], 200),
        ]);

        $this->seed();
        $user = User::where('mobile', '9664588677')->firstOrFail();
        AiSetting::current()->update([
            'crm_base_url' => 'https://crm.infoleena.com',
            'crm_api_token' => 'crm_tok_tabs',
        ]);

        $lw = \Livewire\Livewire::actingAs($user)
            ->test(\App\Livewire\CrmClientsManager::class)
            ->assertSee('Today')
            ->assertSee('Overdue')
            ->assertSee('Upcoming')
            ->assertSee('Completed')
            ->assertSee('Follow-up item (today)')
            ->call('setFollowUpScope', 'overdue')
            ->assertSee('Follow-up item (overdue)')
            ->call('setFollowUpScope', 'upcoming')
            ->assertSee('Follow-up item (upcoming)')
            ->call('setFollowUpScope', 'completed')
            ->assertSee('Follow-up item (completed)');

        // Quick 1-click reschedule from Overdue -> arms scheduled CallLog
        $lw->call('quickRescheduleCrmFollowUp', 15, '2h', 3, 'Mirza Turf', '9594781364', 'Call Mirza Turf');
        $this->assertDatabaseHas('call_logs', [
            'crm_client_id' => 3,
            'crm_followup_id' => 99,
            'status' => 'scheduled',
        ]);

        // 1-click mark follow-up Completed -> cancels armed CallLog & updates CRM
        $lw->call('markCrmFollowUpDone', 99);
        $this->assertDatabaseHas('call_logs', [
            'crm_followup_id' => 99,
            'status' => 'completed',
        ]);
    }

    public function test_on_call_onboarding_requests_whatsapp_images_then_confirms_turf_listed_and_segment_retries_churn_client(): void
    {
        $turfStatusCallCount = 0;
        $crmUpdatedPayloads = [];
        $sentWaMessages = [];

        Http::fake([
            'https://turf.infoleena.com/api/webhooks/whatsapp-onboarding/status/*' => function () use (&$turfStatusCallCount) {
                $turfStatusCallCount++;

                // First check: session active awaiting photos; Second check (during heartbeat poll): photos uploaded & Turf #42 created!
                return $turfStatusCallCount >= 2
                    ? Http::response(['has_session' => true, 'status' => 'completed', 'step' => 'completed', 'turf_id' => 42], 200)
                    : Http::response(['has_session' => true, 'status' => 'active', 'step' => 'photos', 'turf_id' => null], 200);
            },
            'https://turf.infoleena.com/api/webhooks/whatsapp-onboarding/invite' => Http::response([
                'ok' => true,
                'session_id' => 88,
            ], 200),
            'https://turf.infoleena.com/api/webhooks/whatsapp-onboarding' => Http::response([
                'status' => 'PROCESSED',
                'processed' => 1,
            ], 200),
            'https://turf.infoleena.com/*' => Http::response(['ok' => true], 200),
            'https://crm.infoleena.com/api/statuses' => Http::response([
                'status' => true,
                'statuses' => [
                    ['id' => 6, 'name' => 'Converted', 'slug' => 'converted'],
                    ['id' => 7, 'name' => 'Lost', 'slug' => 'lost'],
                ],
            ], 200),
            'https://crm.infoleena.com/api/clients/*/send-message' => function (\Illuminate\Http\Client\Request $req) use (&$sentWaMessages) {
                $sentWaMessages[] = $req->data();

                return Http::response(['status' => true, 'message' => 'Message sent'], 200);
            },
            'https://crm.infoleena.com/api/clients/*/communications' => Http::response([
                'status' => true,
                'follow_up' => ['id' => 77],
            ], 201),
            'https://crm.infoleena.com/api/clients/*' => function (\Illuminate\Http\Client\Request $req) use (&$crmUpdatedPayloads) {
                if ($req->method() === 'PUT') {
                    $crmUpdatedPayloads[] = $req->data();

                    return Http::response(['status' => true], 200);
                }

                return Http::response([
                    'status' => true,
                    'client' => [
                        'id' => 15,
                        'name' => 'JSP Turf',
                        'company' => 'JSP Turf, Cricket Academy',
                        'mobile' => '9922454167',
                        'conversion_band' => 'Cold',
                        'interest_rating' => 2,
                        'conversion_score' => 2,
                        'status' => ['id' => 1, 'name' => 'New'],
                        'source' => ['id' => 10, 'name' => 'Google Maps'],
                    ],
                ], 200);
            },
            'https://crm.infoleena.com/*' => Http::response(['status' => true, 'today' => [], 'overdue' => []], 200),
        ]);

        $this->seed();
        $setting = AiSetting::current();
        $setting->update([
            'crm_base_url' => 'https://crm.infoleena.com',
            'crm_api_token' => 'crm_tok_e2e',
            'cold_max_followups' => 3,
            'warm_max_followups' => 4,
            'hot_max_followups' => 5,
        ]);

        $agent = VoiceAgent::where('workflow_type', 'onboarding')->firstOrFail();

        // PART A: Owner chooses "on_call" onboarding -> sends WA Image Upload prompt -> once photos arrive, sends Turf Listed Confirmation!
        $onCall = CallLog::create([
            'voice_agent_id' => $agent->id,
            'crm_client_id' => 15,
            'direction' => 'outbound',
            'workflow_type' => 'onboarding',
            'phone_number' => '9922454167',
            'contact_name' => 'JSP Turf',
            'status' => 'in_progress',
        ]);

        $this->withHeaders(['X-Bridge-Token' => $setting->bridge_token])
            ->postJson("/api/bridge/calls/{$onCall->id}/event", [
                'status' => 'completed',
                'answered' => true,
                'duration_seconds' => 84,
                'outcome' => 'completed',
                'summary' => 'Completed on-call onboarding for JSP Turf.',
                'extracted_data' => [
                    'preferred_onboarding_method' => 'on_call',
                    'on_call_onboarding_complete' => true,
                    'request_image_update' => true,
                    'owner_name' => 'Jatin Patil',
                    'turf_name' => 'JSP Turf Arena',
                    'city' => 'Pune',
                    'sports' => 'Box Cricket, Football',
                    'surface_type' => 'Artificial Grass',
                    'operating_hours' => '6 AM to 12 Midnight',
                    'weekday_price' => '₹900',
                    'weekend_price' => '₹1200',
                ],
            ])->assertOk();

        $onCall->refresh();
        $this->assertSame('on_call', $onCall->preferred_onboarding_method);
        $this->assertSame('awaiting_images', $onCall->onboarding_state);
        $this->assertNotEmpty($sentWaMessages);
        $this->assertStringContainsString('photos', $sentWaMessages[0]['body']);

        // Next heartbeat polls turf.infoleena.com -> detects Turf #42 photos completed -> dispatches Turf Listed Confirmation & marks Converted (status_id=6)!
        \Illuminate\Support\Facades\Cache::forget('turf_awaiting_images_poll_lock');
        $turfStatusCallCount = 2;

        $this->withHeaders(['X-Bridge-Token' => $setting->bridge_token])
            ->postJson('/api/bridge/heartbeat', ['modem_connected' => true])
            ->assertOk();

        $this->assertSame('listed_confirmed', $onCall->fresh()->onboarding_state);
        $this->assertStringContainsString('LISTED', collect($sentWaMessages)->last()['body']);
        $this->assertContains(['status_id' => 6], $crmUpdatedPayloads);

        // PART B: Cold segment client (max 3 follow-ups):
        // Attempt 1 (unreachable/no_answer) -> reschedules
        // Attempt 2 (network_issue/failed) -> reschedules
        // Attempt 3 (not_interested) -> hits Cold limit (3/3) -> marks Churned (Lost, status_id=7) & stops rescheduling!
        $c1 = CallLog::create([
            'voice_agent_id' => $agent->id,
            'crm_client_id' => 15,
            'direction' => 'outbound',
            'phone_number' => '9922454167',
            'status' => 'dialing',
        ]);
        $this->withHeaders(['X-Bridge-Token' => $setting->bridge_token])
            ->postJson("/api/bridge/calls/{$c1->id}/event", [
                'status' => 'no_answer',
                'outcome' => 'unanswered',
            ])->assertOk();

        $scheduledAfter1 = CallLog::where('crm_client_id', 15)->where('status', 'scheduled')->latest('id')->first();
        $this->assertNotNull($scheduledAfter1);
        $this->assertSame(1, $scheduledAfter1->followup_attempt);

        // Attempt 2: network issue
        $scheduledAfter1->update(['status' => 'in_progress']);
        $this->withHeaders(['X-Bridge-Token' => $setting->bridge_token])
            ->postJson("/api/bridge/calls/{$scheduledAfter1->id}/event", [
                'status' => 'failed',
                'outcome' => 'network_issue',
            ])->assertOk();

        $scheduledAfter2 = CallLog::where('crm_client_id', 15)->where('status', 'scheduled')->latest('id')->first();
        $this->assertNotNull($scheduledAfter2);
        $this->assertSame(2, $scheduledAfter2->followup_attempt);

        // Attempt 3: reaches Cold segment max (3/3) -> marks Churned (status_id = 7) and schedules NO 4th call!
        $scheduledAfter2->update(['status' => 'in_progress']);
        $this->withHeaders(['X-Bridge-Token' => $setting->bridge_token])
            ->postJson("/api/bridge/calls/{$scheduledAfter2->id}/event", [
                'status' => 'completed',
                'answered' => true,
                'outcome' => 'not_interested',
            ])->assertOk();

        $this->assertSame('churned', $scheduledAfter2->fresh()->onboarding_state);
        $this->assertSame(0, CallLog::where('crm_client_id', 15)->where('status', 'scheduled')->count());
        $this->assertContains(['status_id' => 7], $crmUpdatedPayloads);
    }

    public function test_customer_selected_language_locks_and_persists_across_all_future_inbound_outbound_and_rescheduled_calls(): void
    {
        Http::fake([
            'https://crm.infoleena.com/api/clients/*/communications' => Http::response([
                'status' => true,
                'follow_up' => ['id' => 301],
            ], 201),
            'https://crm.infoleena.com/api/*' => Http::response(['status' => true, 'today' => [], 'overdue' => []], 200),
        ]);

        $this->seed();
        $setting = AiSetting::current();
        $setting->update([
            'crm_base_url' => 'https://crm.infoleena.com',
            'crm_api_token' => 'crm_tok_lang_lock',
        ]);

        $agent = VoiceAgent::where('workflow_type', 'onboarding')->firstOrFail();

        // 1. First call starts in Auto-Detect; on Turn 1 customer chooses Tamil ("Tamil (தமிழ்)")
        $call1 = CallLog::create([
            'voice_agent_id' => $agent->id,
            'crm_client_id' => 23,
            'direction' => 'outbound',
            'workflow_type' => 'onboarding',
            'phone_number' => '+91 98201 12233',
            'contact_name' => 'Chennai Striker Arena',
            'language' => 'Auto-Detect (All Indian Languages)',
            'status' => 'in_progress',
        ]);

        $this->withHeaders(['X-Bridge-Token' => $setting->bridge_token])
            ->postJson("/api/bridge/calls/{$call1->id}/event", [
                'status' => 'in_progress',
                'detected_language' => 'Tamil',
                'explicit_language_change' => false,
                'messages' => [
                    ['role' => 'caller', 'content' => 'Vanakkam, Tamil la pesunga'],
                    ['role' => 'agent', 'content' => 'வணக்கம்! உங்களுக்கு வாட்ஸ்அப் அல்லது போன் கால் மூலம் இணைவது விருப்பமா?'],
                ],
            ])->assertOk();

        $this->assertSame('Tamil (தமிழ்)', $call1->fresh()->language);
        $this->assertSame('Tamil (தமிழ்)', \App\Support\IndianLanguages::recallForPhone('09820112233'));

        // 2. Turn 2: Customer says an English phrase ("Call me after some time") WITHOUT requesting a language switch ->
        // even if a model sent detected_language="English" with explicit_language_change=false, Tamil MUST stay locked
        // AND the auto-rescheduled callback MUST inherit "Tamil (தமிழ்)"!
        $rescheduleIst = now('Asia/Kolkata')->addHour()->format('Y-m-d H:i:s');
        $this->withHeaders(['X-Bridge-Token' => $setting->bridge_token])
            ->postJson("/api/bridge/calls/{$call1->id}/event", [
                'status' => 'completed',
                'answered' => true,
                'duration_seconds' => 34,
                'outcome' => 'callback_requested',
                'detected_language' => 'English',
                'explicit_language_change' => false,
                'summary' => 'Customer requested callback in 1 hour.',
                'extracted_data' => [
                    'reschedule_at' => $rescheduleIst,
                    'reschedule_reason' => 'Busy right now',
                ],
            ])->assertOk();

        $this->assertSame('Tamil (தமிழ்)', $call1->fresh()->language);

        $rescheduledCall = CallLog::where('status', 'scheduled')
            ->where('crm_client_id', 23)
            ->latest('id')
            ->firstOrFail();
        $this->assertSame('Tamil (தமிழ்)', $rescheduledCall->language);

        // 3. When the rescheduled call becomes due, formatCallSpec passes locked_language = "Tamil (தமிழ்)" to the voice worker!
        $this->travelTo(\Carbon\Carbon::parse($rescheduleIst, 'Asia/Kolkata')->addSeconds(5));
        $hb = $this->withHeaders(['X-Bridge-Token' => $setting->bridge_token])
            ->postJson('/api/bridge/heartbeat', ['modem_connected' => true])
            ->assertOk();

        $hb->assertJsonPath('next_outbound_call.id', $rescheduledCall->id)
            ->assertJsonPath('next_outbound_call.language', 'Tamil (தமிழ்)')
            ->assertJsonPath('next_outbound_call.locked_language', 'Tamil (தமிழ்)');

        // 4. Future Inbound Call from the same customer (+919820112233) automatically greets & locks in "Tamil (தமிழ்)"!
        $inboundResp = $this->withHeaders(['X-Bridge-Token' => $setting->bridge_token])
            ->postJson('/api/bridge/calls/inbound', [
                'phone_number' => '+919820112233',
            ])->assertOk();

        $inboundResp->assertJsonPath('call.language', 'Tamil (தமிழ்)')
            ->assertJsonPath('call.locked_language', 'Tamil (தமிழ்)');

        // 5. If the customer later EXPLICITLY asks to switch to Marathi ("explicit_language_change" = true), the permanent preference updates cleanly!
        $inboundCallId = $inboundResp->json('call.id');
        $this->withHeaders(['X-Bridge-Token' => $setting->bridge_token])
            ->postJson("/api/bridge/calls/{$inboundCallId}/event", [
                'status' => 'in_progress',
                'detected_language' => 'Marathi',
                'explicit_language_change' => true,
            ])->assertOk();

        $this->assertSame('Marathi (मराठी)', \App\Support\IndianLanguages::recallForPhone('9820112233'));
    }
}
