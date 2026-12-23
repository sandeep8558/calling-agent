<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('call_logs') && Schema::hasColumn('call_logs', 'lead_id')) {
            try {
                Schema::table('call_logs', function (Blueprint $table) {
                    $table->dropConstrainedForeignId('lead_id');
                });
            } catch (\Throwable) {
                Schema::table('call_logs', function (Blueprint $table) {
                    $table->dropColumn('lead_id');
                });
            }
        }

        Schema::dropIfExists('leads');
    }

    public function down(): void
    {
        // Intentionally dropped: crm.infoleena.com is the single source of truth for leads & clients
    }
};
