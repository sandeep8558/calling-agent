<?php

namespace App\Livewire;

use App\Models\AiTask;
use App\Models\Contact;
use App\Models\GoogleAccount;
use App\Models\Lead;
use App\Services\AiTaskPlannerService;
use App\Services\InfoleenaCrmService;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Symfony\Component\HttpFoundation\StreamedResponse;

#[Layout('layouts.app')]
class AiTaskCenter extends Component
{
    public string $task_prompt = '';
    public array $selected_google_account_ids = [];
    public array $selected_contact_ids = [];
    public array $selected_lead_ids = [];
    public array $selected_client_ids = [];
    public string $extra_targets_csv = '';

    public ?int $activeTaskId = null;
    public string $editable_greeting = '';
    public string $editable_system_prompt = '';

    public function mount(): void
    {
        $latest = AiTask::query()->latest()->first();
        if ($latest) {
            $this->selectTask($latest->id);
        }
    }

    public function useTemplate(string $type): void
    {
        $this->task_prompt = match ($type) {
            'onboarding' => 'Call Sandeep Rathod (9664588677) to onboard his sports turf onto turf.infoleena.com under our 30-day 0% commission free trial. Confirm his turf name, city, sports offered, operating hours, and weekday/weekend hourly rates, then send him the WhatsApp Onboarding Bot invite and hand over a full onboarding report.',
            'marketing' => 'Call our saved turf owner contacts to pitch turf.infoleena.com — highlight 20%-50% advance online payment protection against no-shows, 2-tap walk-in slot lock, 30-day 0% commission free trial, and the ₹999/month First 100 Turfs Founder Offer. Send the WhatsApp trial link to anyone interested and give me a conversion report.',
            'resolution' => 'Call 9664588677 to follow up on their recent turf.infoleena.com account experience, check if they have any pending questions about bookings, 7-day refunds, bank payouts, or slot locking, resolve them clearly in their preferred Indian language, and hand over a resolution report.',
            default => '',
        };
    }

    public function planOnly(AiTaskPlannerService $planner): void
    {
        $this->validate([
            'task_prompt' => ['required', 'string', 'min:12', 'max:5000'],
        ]);

        $task = $planner->createPlan(
            taskPrompt: trim($this->task_prompt),
            selectedContactIds: array_map('intval', $this->selected_contact_ids),
            extraTargetsCsv: $this->extra_targets_csv,
            userId: Auth::id(),
            selectedGoogleAccountIds: array_map('intval', $this->selected_google_account_ids),
            selectedLeadIds: array_map('intval', $this->selected_lead_ids),
            selectedClientIds: array_map('intval', $this->selected_client_ids)
        );

        $this->reset(['task_prompt', 'selected_google_account_ids', 'selected_contact_ids', 'selected_lead_ids', 'selected_client_ids', 'extra_targets_csv']);
        $this->selectTask($task->id);
        session()->flash('task_msg', 'AI Execution Plan ready! Review the strategy and script below, then click Approve & Execute Calls.');
    }

    public function planAndExecute(AiTaskPlannerService $planner): void
    {
        $this->validate([
            'task_prompt' => ['required', 'string', 'min:12', 'max:5000'],
        ]);

        $task = $planner->createPlan(
            taskPrompt: trim($this->task_prompt),
            selectedContactIds: array_map('intval', $this->selected_contact_ids),
            extraTargetsCsv: $this->extra_targets_csv,
            userId: Auth::id(),
            selectedGoogleAccountIds: array_map('intval', $this->selected_google_account_ids),
            selectedLeadIds: array_map('intval', $this->selected_lead_ids),
            selectedClientIds: array_map('intval', $this->selected_client_ids)
        );

        try {
            $planner->executeTask($task);
            $this->reset(['task_prompt', 'selected_google_account_ids', 'selected_contact_ids', 'selected_lead_ids', 'selected_client_ids', 'extra_targets_csv']);
            $this->selectTask($task->id);
            session()->flash('task_msg', "AI Plan generated and {$task->total_calls} call(s) queued! The 4G Voice Worker is executing your mission now.");
        } catch (\Throwable $e) {
            $this->selectTask($task->id);
            session()->flash('task_err', $e->getMessage());
        }
    }

    public function selectTask(int $taskId): void
    {
        $task = AiTask::find($taskId);
        if (! $task) {
            return;
        }
        $this->activeTaskId = $task->id;
        $this->editable_greeting = (string) $task->custom_greeting;
        $this->editable_system_prompt = (string) $task->custom_system_prompt;
    }

    public function approveAndExecute(AiTaskPlannerService $planner): void
    {
        $task = AiTask::findOrFail($this->activeTaskId);

        if ($task->status === 'planned') {
            $task->update([
                'custom_greeting' => trim($this->editable_greeting) ?: $task->custom_greeting,
                'custom_system_prompt' => trim($this->editable_system_prompt) ?: $task->custom_system_prompt,
            ]);
            try {
                $planner->executeTask($task);
                session()->flash('task_msg', 'Mission approved and dispatched to the 4G Voice Worker!');
            } catch (\Throwable $e) {
                session()->flash('task_err', $e->getMessage());
            }
        }
    }

    public function cancelRemainingCalls(AiTaskPlannerService $planner): void
    {
        $task = AiTask::findOrFail($this->activeTaskId);

        foreach ($task->callLogs()->whereIn('status', ['queued', 'dialing', 'ringing', 'in_progress'])->get() as $call) {
            if ($call->status === 'queued') {
                $call->update([
                    'should_hangup' => true,
                    'status' => 'completed',
                    'outcome' => 'cancelled',
                    'summary' => 'Cancelled by operator during task execution.',
                    'ended_at' => now(),
                ]);
            } else {
                $call->update(['should_hangup' => true]);
            }
        }

        $planner->syncProgressAndMaybeGenerateReport($task->fresh());
        session()->flash('task_msg', 'Cancelled remaining queued calls and generated handover report.');
    }

    public function regenerateReport(AiTaskPlannerService $planner): void
    {
        $task = AiTask::with(['callLogs.messages', 'agent'])->findOrFail($this->activeTaskId);
        $report = $planner->generateHandoverReport($task);
        $task->update([
            'report_json' => $report,
            'status' => $task->completed_calls >= max(1, $task->total_calls) ? 'completed' : $task->status,
            'completed_at' => $task->completed_at ?: now(),
        ]);
        session()->flash('task_msg', 'Executive Handover Report refreshed!');
    }

    public function downloadCsvReport(): StreamedResponse
    {
        $task = AiTask::findOrFail($this->activeTaskId);
        $rows = data_get($task->report_json, 'recipient_reports', []);

        return response()->streamDownload(function () use ($task, $rows) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Task', $task->title]);
            fputcsv($out, ['Executive Summary', data_get($task->report_json, 'executive_summary', '')]);
            fputcsv($out, []);
            fputcsv($out, ['Recipient', 'Phone', 'Status', 'Outcome', 'Language', 'Duration (s)', 'WhatsApp Sent', 'Escalation', 'Key Findings']);
            foreach ($rows as $r) {
                fputcsv($out, [
                    $r['recipient'] ?? '',
                    $r['phone'] ?? '',
                    $r['status'] ?? '',
                    $r['outcome'] ?? '',
                    $r['language'] ?? '',
                    $r['duration_seconds'] ?? 0,
                    ! empty($r['whatsapp_sent']) ? 'Yes' : 'No',
                    ! empty($r['escalation_required']) ? 'Yes' : 'No',
                    $r['key_findings'] ?? '',
                ]);
            }
            fclose($out);
        }, "ai-task-report-{$task->id}.csv");
    }

    public function render(AiTaskPlannerService $planner, InfoleenaCrmService $crm)
    {
        $activeTask = $this->activeTaskId
            ? AiTask::with(['agent', 'callLogs.messages'])->find($this->activeTaskId)
            : null;

        if ($activeTask && $activeTask->status === 'executing') {
            $planner->syncProgressAndMaybeGenerateReport($activeTask);
            $activeTask->refresh()->load(['agent', 'callLogs.messages']);
        }

        $liveClients = $crm->isConfigured()
            ? collect($crm->fetchClients(['per_page' => 80])['items'] ?? [])
            : collect();

        return view('livewire.ai-task-center', [
            'googleAccounts' => GoogleAccount::where('user_id', Auth::id())->orderBy('id')->get(),
            'contacts' => Contact::with('googleAccount')->orderBy('name')->limit(80)->get(),
            'leads' => Lead::query()->orderBy('name')->limit(80)->get(),
            'clients' => $liveClients,
            'tasks' => AiTask::query()->latest()->limit(15)->get(),
            'activeTask' => $activeTask,
        ]);
    }
}
