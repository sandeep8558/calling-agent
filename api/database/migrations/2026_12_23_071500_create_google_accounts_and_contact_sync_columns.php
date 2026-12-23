<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('google_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('google_user_id', 100)->nullable()->index();
            $table->string('email');
            $table->string('name')->nullable();
            $table->string('avatar', 500)->nullable();
            $table->string('account_label', 80)->nullable(); // e.g. Personal, Work, Sales Team
            $table->longText('access_token');
            $table->longText('refresh_token')->nullable();
            $table->timestamp('token_expires_at')->nullable();
            $table->text('sync_token')->nullable();
            $table->unsignedInteger('contacts_count')->default(0);
            $table->timestamp('last_synced_at')->nullable();
            $table->text('last_sync_error')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['user_id', 'email']);
        });

        Schema::table('contacts', function (Blueprint $table) {
            $table->foreignId('google_account_id')->nullable()->after('id')->constrained('google_accounts')->nullOnDelete();
            $table->string('google_resource_name', 120)->nullable()->after('google_account_id')->index();
        });

        Schema::table('ai_settings', function (Blueprint $table) {
            $table->string('google_client_id', 255)->nullable()->after('turf_webhook_key');
            $table->text('google_client_secret')->nullable()->after('google_client_id');
        });
    }

    public function down(): void
    {
        Schema::table('ai_settings', function (Blueprint $table) {
            $table->dropColumn(['google_client_id', 'google_client_secret']);
        });

        Schema::table('contacts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('google_account_id');
            $table->dropColumn('google_resource_name');
        });

        Schema::dropIfExists('google_accounts');
    }
};
