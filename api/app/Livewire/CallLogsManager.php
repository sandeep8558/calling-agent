<?php

namespace App\Livewire;

use App\Models\CallLog;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
class CallLogsManager extends Component
{
    use WithPagination;

    public string $search = '';
    public string $direction = '';
    public ?int $selectedCallId = null;

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function viewTranscript(int $callId): void
    {
        $this->selectedCallId = $callId;
    }

    public function render()
    {
        $calls = CallLog::with('agent')
            ->withCount('messages')
            ->when($this->direction !== '', fn ($q) => $q->where('direction', $this->direction))
            ->when($this->search !== '', function ($q) {
                $s = "%{$this->search}%";
                $q->where(fn ($sub) => $sub->where('phone_number', 'like', $s)->orWhere('contact_name', 'like', $s)->orWhere('summary', 'like', $s));
            })
            ->latest()
            ->paginate(15);

        $selectedCall = $this->selectedCallId
            ? CallLog::with(['agent', 'messages'])->find($this->selectedCallId)
            : null;

        return view('livewire.call-logs-manager', [
            'calls' => $calls,
            'selectedCall' => $selectedCall,
        ]);
    }
}
