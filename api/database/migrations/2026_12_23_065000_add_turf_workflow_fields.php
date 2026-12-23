<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('voice_agents', function (Blueprint $table) {
            $table->string('workflow_type', 40)->default('general')->after('role_title'); // onboarding | marketing | resolution | general
            $table->boolean('auto_send_whatsapp_invite')->default(false)->after('is_default');
        });

        Schema::table('call_logs', function (Blueprint $table) {
            $table->string('workflow_type', 40)->nullable()->after('direction')->index();
            $table->json('extracted_data')->nullable()->after('summary');
            $table->boolean('whatsapp_invite_sent')->default(false)->after('extracted_data');
            $table->boolean('crm_synced')->default(false)->after('whatsapp_invite_sent');
            $table->boolean('escalation_required')->default(false)->after('crm_synced');
            $table->boolean('escalation_resolved')->default(false)->after('escalation_required');
        });

        Schema::table('ai_settings', function (Blueprint $table) {
            $table->unsignedBigInteger('inbound_agent_id')->nullable()->after('default_agent_id');
            $table->string('turf_api_base_url')->default('https://turf.infoleena.com')->after('max_turns');
            $table->string('crm_intake_url')->default('https://crm.infoleena.com/api/webhooks/lead-intake')->after('turf_api_base_url');
            $table->string('turf_webhook_key')->default('lits_crm_intake_2026')->after('crm_intake_url');
            $table->boolean('auto_sync_turf_webhooks')->default(true)->after('turf_webhook_key');
        });
    }

    public function down(): void
    {
        Schema::table('voice_agents', function (Blueprint $table) {
            $table->dropColumn(['workflow_type', 'auto_send_whatsapp_invite']);
        });

        Schema::table('call_logs', function (Blueprint $table) {
            $table->dropColumn([
                'workflow_type',
                'extracted_data',
                'whatsapp_invite_sent',
                'crm_synced',
                'escalation_required',
                'escalation_resolved',
            ]);
        });

        Schema::table('ai_settings', function (Blueprint $table) {
            $table->dropColumn([
                'inbound_agent_id',
                'turf_api_base_url',
                'crm_intake_url',
                'turf_webhook_key',
                'auto_sync_turf_webhooks',
            ]);
        });
    }
};
