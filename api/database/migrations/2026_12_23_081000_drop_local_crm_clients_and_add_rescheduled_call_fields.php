<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('call_logs')) {
            // Drop foreign key constraint to local crm_clients while keeping crm_client_id as remote CRM integer ID
            try {
                Schema::table('call_logs', function (Blueprint $table) {
                    $table->dropForeign(['crm_client_id']);
                });
            } catch (\Throwable) {
                // SQLite in-memory testing or already dropped
            }

            Schema::table('call_logs', function (Blueprint $table) {
                if (! Schema::hasColumn('call_logs', 'crm_followup_id')) {
                    $table->unsignedBigInteger('crm_followup_id')->nullable()->index()->after('crm_client_id');
                }
                if (! Schema::hasColumn('call_logs', 'scheduled_for')) {
                    $table->timestamp('scheduled_for')->nullable()->index()->after('status');
                }
            });
        }

        // Zero double storage: drop local duplicate crm_clients table completely
        Schema::dropIfExists('crm_clients');

        Schema::table('contacts', function (Blueprint $table) {
            if (! Schema::hasColumn('contacts', 'crm_client_id')) {
                $table->unsignedBigInteger('crm_client_id')->nullable()->index()->after('google_resource_name');
            }
        });

        Schema::table('ai_settings', function (Blueprint $table) {
            if (! Schema::hasColumn('ai_settings', 'crm_auto_dial_followups')) {
                $table->boolean('crm_auto_dial_followups')->default(true)->after('crm_last_synced_at');
            }
            if (! Schema::hasColumn('ai_settings', 'crm_followup_cursor_at')) {
                $table->timestamp('crm_followup_cursor_at')->nullable()->after('crm_auto_dial_followups');
            }
        });

        DB::table('ai_settings')->whereNull('crm_followup_cursor_at')->update([
            'crm_followup_cursor_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::table('ai_settings', function (Blueprint $table) {
            $table->dropColumn(['crm_auto_dial_followups', 'crm_followup_cursor_at']);
        });

        Schema::table('contacts', function (Blueprint $table) {
            $table->dropColumn('crm_client_id');
        });

        Schema::table('call_logs', function (Blueprint $table) {
            $table->dropColumn(['crm_followup_id', 'scheduled_for']);
        });
    }
};
