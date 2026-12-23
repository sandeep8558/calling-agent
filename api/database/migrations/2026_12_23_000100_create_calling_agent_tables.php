<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('voice_agents', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('role_title')->nullable();
            $table->string('language', 80)->default('English / Hinglish');
            $table->string('tts_engine', 40)->default('gemini_tts');
            $table->string('voice_name', 50)->default('Aoede');
            $table->text('greeting_message');
            $table->longText('system_prompt');
            $table->decimal('listen_seconds', 4, 1)->default(4.8);
            $table->unsignedSmallInteger('max_turns')->default(8);
            $table->boolean('is_active')->default(true);
            $table->boolean('is_default')->default(false);
            $table->timestamps();
        });

        Schema::create('contacts', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('phone', 25)->index();
            $table->string('email')->nullable();
            $table->string('company')->nullable();
            $table->string('tags')->nullable();
            $table->text('context_notes')->nullable();
            $table->string('status', 30)->default('new');
            $table->timestamp('last_called_at')->nullable();
            $table->timestamps();
        });

        Schema::create('call_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('voice_agent_id')->nullable()->constrained('voice_agents')->nullOnDelete();
            $table->foreignId('contact_id')->nullable()->constrained('contacts')->nullOnDelete();
            $table->foreignId('initiated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('direction', 20)->default('outbound'); // outbound | inbound | web_test
            $table->string('phone_number', 30)->index();
            $table->string('contact_name')->nullable();
            $table->text('context_notes')->nullable();
            $table->string('status', 30)->default('queued')->index(); // queued | dialing | ringing | in_progress | completed | no_answer | failed
            $table->string('outcome', 40)->default('ongoing');
            $table->boolean('should_hangup')->default(false);
            $table->unsignedInteger('duration_seconds')->default(0);
            $table->string('recording_path')->nullable();
            $table->text('summary')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('answered_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->timestamps();
        });

        Schema::create('call_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('call_log_id')->constrained('call_logs')->cascadeOnDelete();
            $table->string('role', 20); // agent | caller | system
            $table->text('content');
            $table->unsignedInteger('latency_ms')->default(0);
            $table->timestamps();
        });

        Schema::create('ai_settings', function (Blueprint $table) {
            $table->id();
            $table->text('gemini_api_key')->nullable();
            $table->string('gemini_model', 80)->default('gemini-3.1-flash-lite');
            $table->string('tts_engine', 40)->default('gemini_tts');
            $table->string('tts_voice', 50)->default('Aoede');
            $table->string('bridge_token', 100)->unique();
            $table->boolean('auto_answer_inbound')->default(true);
            $table->unsignedBigInteger('default_agent_id')->nullable();
            $table->decimal('listen_seconds', 4, 1)->default(4.8);
            $table->unsignedSmallInteger('max_turns')->default(8);
            $table->boolean('modem_connected')->default(false);
            $table->string('modem_device_name')->nullable();
            $table->string('modem_firmware')->nullable();
            $table->string('modem_sim_number', 30)->nullable();
            $table->string('modem_carrier', 60)->nullable();
            $table->unsignedSmallInteger('modem_signal_csq')->default(0);
            $table->boolean('modem_volte_ready')->default(false);
            $table->timestamp('last_heartbeat_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_settings');
        Schema::dropIfExists('call_messages');
        Schema::dropIfExists('call_logs');
        Schema::dropIfExists('contacts');
        Schema::dropIfExists('voice_agents');
    }
};
