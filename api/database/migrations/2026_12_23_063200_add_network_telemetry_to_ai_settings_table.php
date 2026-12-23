<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_settings', function (Blueprint $table) {
            $table->string('modem_network_type', 40)->nullable()->after('modem_carrier');
            $table->string('modem_band', 50)->nullable()->after('modem_network_type');
            $table->string('modem_operator_code', 20)->nullable()->after('modem_band');
            $table->string('modem_registration', 40)->nullable()->after('modem_operator_code');
            $table->smallInteger('modem_rsrp')->nullable()->after('modem_signal_csq');
            $table->smallInteger('modem_rsrq')->nullable()->after('modem_rsrp');
            $table->smallInteger('modem_sinr')->nullable()->after('modem_rsrq');
        });
    }

    public function down(): void
    {
        Schema::table('ai_settings', function (Blueprint $table) {
            $table->dropColumn([
                'modem_network_type',
                'modem_band',
                'modem_operator_code',
                'modem_registration',
                'modem_rsrp',
                'modem_rsrq',
                'modem_sinr',
            ]);
        });
    }
};
