<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('voice_agent_id')->nullable()->constrained('voice_agents')->nullOnDelete();
            $table->string('title');
            $table->longText('task_prompt');
            $table->string('workflow_type', 40)->default('general');
            $table->string('status', 30)->default('planned')->index(); // planned | executing | completed | cancelled | failed
            $table->text('custom_greeting')->nullable();
            $table->longText('custom_system_prompt')->nullable();
            $table->json('plan_json')->nullable();
            $table->unsignedInteger('total_calls')->default(0);
            $table->unsignedInteger('completed_calls')->default(0);
            $table->unsignedInteger('successful_calls')->default(0);
            $table->json('report_json')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });

        Schema::table('call_logs', function (Blueprint $table) {
            $table->foreignId('ai_task_id')->nullable()->after('id')->constrained('ai_tasks')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('call_logs', function (Blueprint $table) {
            $table->dropConstrainedForeignId('ai_task_id');
        });

        Schema::dropIfExists('ai_tasks');
    }
};
