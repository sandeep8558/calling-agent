<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('leads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contact_id')->nullable()->constrained('contacts')->nullOnDelete();
            $table->string('name');
            $table->string('phone', 25)->index();
            $table->string('email')->nullable();
            $table->string('business_name')->nullable();
            $table->string('city', 100)->nullable();
            $table->string('source', 60)->default('Manual'); // Google Contacts | Outbound Call | Inbound Call | CSV Campaign | turf.infoleena.com
            $table->string('preferred_language', 80)->nullable();
            $table->string('stage', 40)->default('new')->index(); // new | attempted | interested | callback_scheduled | trial_started | converted | lost
            $table->timestamp('callback_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamp('last_called_at')->nullable();
            $table->unsignedBigInteger('converted_client_id')->nullable();
            $table->timestamps();
        });

        Schema::create('crm_clients', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contact_id')->nullable()->constrained('contacts')->nullOnDelete();
            $table->foreignId('lead_id')->nullable()->constrained('leads')->nullOnDelete();
            $table->string('name');
            $table->string('phone', 25)->index();
            $table->string('email')->nullable();
            $table->string('company_name')->nullable(); // Turf / Arena / Business Name
            $table->string('city', 100)->nullable();
            $table->string('plan_tier', 60)->default('30-Day Free Trial'); // 30-Day Free Trial | Founder Offer ₹999/mo | Annual ₹9,999/yr | 8% Pay-Per-Booking
            $table->string('account_status', 40)->default('onboarding')->index(); // onboarding | active | renewal_due | paused | churned
            $table->string('preferred_language', 80)->nullable();
            $table->json('turf_details')->nullable();
            $table->text('notes')->nullable();
            $table->timestamp('onboarded_at')->nullable();
            $table->timestamp('last_called_at')->nullable();
            $table->timestamps();
        });

        Schema::table('call_logs', function (Blueprint $table) {
            $table->foreignId('lead_id')->nullable()->after('contact_id')->constrained('leads')->nullOnDelete();
            $table->foreignId('crm_client_id')->nullable()->after('lead_id')->constrained('crm_clients')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('call_logs', function (Blueprint $table) {
            $table->dropConstrainedForeignId('crm_client_id');
            $table->dropConstrainedForeignId('lead_id');
        });

        Schema::dropIfExists('crm_clients');
        Schema::dropIfExists('leads');
    }
};
