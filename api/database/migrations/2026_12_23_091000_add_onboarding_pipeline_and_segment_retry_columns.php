<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('call_logs', function (Blueprint $table) {
            if (! Schema::hasColumn('call_logs', 'followup_attempt')) {
                $table->unsignedTinyInteger('followup_attempt')->default(0)->after('crm_followup_id');
            }
            if (! Schema::hasColumn('call_logs', 'preferred_onboarding_method')) {
                $table->string('preferred_onboarding_method', 30)->nullable()->after('workflow_type');
            }
            if (! Schema::hasColumn('call_logs', 'onboarding_state')) {
                $table->string('onboarding_state', 40)->nullable()->index()->after('whatsapp_invite_sent');
            }
        });

        Schema::table('ai_settings', function (Blueprint $table) {
            if (! Schema::hasColumn('ai_settings', 'cold_max_followups')) {
                $table->unsignedTinyInteger('cold_max_followups')->default(3)->after('crm_followup_cursor_at');
            }
            if (! Schema::hasColumn('ai_settings', 'warm_max_followups')) {
                $table->unsignedTinyInteger('warm_max_followups')->default(4)->after('cold_max_followups');
            }
            if (! Schema::hasColumn('ai_settings', 'hot_max_followups')) {
                $table->unsignedTinyInteger('hot_max_followups')->default(5)->after('warm_max_followups');
            }
        });
    }

    public function down(): void
    {
        Schema::table('ai_settings', function (Blueprint $table) {
            $table->dropColumn(['cold_max_followups', 'warm_max_followups', 'hot_max_followups']);
        });

        Schema::table('call_logs', function (Blueprint $table) {
            $table->dropColumn(['followup_attempt', 'preferred_onboarding_method', 'onboarding_state']);
        });
    }
};
