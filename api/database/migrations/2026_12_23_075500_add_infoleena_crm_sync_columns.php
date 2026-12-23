<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_settings', function (Blueprint $table) {
            $table->string('crm_base_url')->default('https://crm.infoleena.com')->after('turf_api_base_url');
            $table->string('crm_api_login')->nullable()->after('crm_intake_url');
            $table->text('crm_api_token')->nullable()->after('crm_api_login');
            $table->timestamp('crm_last_synced_at')->nullable()->after('crm_api_token');
        });

        Schema::table('crm_clients', function (Blueprint $table) {
            $table->unsignedBigInteger('external_crm_id')->nullable()->unique()->after('id');
            $table->string('whatsapp_number', 25)->nullable()->after('phone');
            $table->string('crm_status', 60)->nullable()->index()->after('account_status');
            $table->string('crm_source', 80)->nullable()->index()->after('crm_status');
            $table->json('crm_categories')->nullable()->after('crm_source');
            $table->unsignedTinyInteger('interest_rating')->default(0)->after('crm_categories');
            $table->unsignedTinyInteger('conversion_score')->default(0)->after('interest_rating');
            $table->string('conversion_band', 20)->default('Cold')->index()->after('conversion_score');
            $table->timestamp('next_follow_up_at')->nullable()->after('last_called_at');
            $table->timestamp('crm_synced_at')->nullable()->after('next_follow_up_at');
        });
    }

    public function down(): void
    {
        Schema::table('crm_clients', function (Blueprint $table) {
            $table->dropUnique(['external_crm_id']);
            $table->dropColumn([
                'external_crm_id',
                'whatsapp_number',
                'crm_status',
                'crm_source',
                'crm_categories',
                'interest_rating',
                'conversion_score',
                'conversion_band',
                'next_follow_up_at',
                'crm_synced_at',
            ]);
        });

        Schema::table('ai_settings', function (Blueprint $table) {
            $table->dropColumn([
                'crm_base_url',
                'crm_api_login',
                'crm_api_token',
                'crm_last_synced_at',
            ]);
        });
    }
};
