<?php

use App\Http\Controllers\Api\BrowserVoiceController;
use App\Http\Controllers\GitController;
use App\Http\Controllers\GoogleContactsAuthController;
use App\Livewire\AgentsManager;
use App\Livewire\AiTaskCenter;
use App\Livewire\BrowserStudio;
use App\Livewire\CallLogsManager;
use App\Livewire\CommandCenter;
use App\Livewire\ContactsManager;
use App\Livewire\CrmClientsManager;
use App\Livewire\LeadsManager;
use App\Livewire\SettingsManager;
use App\Livewire\TurfWorkflowsHub;
use Illuminate\Support\Facades\Route;

Route::view('/', 'welcome');

Route::middleware(['auth'])->group(function () {
    Route::get('/dashboard', CommandCenter::class)->name('dashboard');
    Route::get('/tasks', AiTaskCenter::class)->name('tasks');
    Route::get('/turf-workflows', TurfWorkflowsHub::class)->name('turf.workflows');
    Route::get('/agents', AgentsManager::class)->name('agents');
    Route::get('/contacts', ContactsManager::class)->name('contacts');
    Route::get('/leads', LeadsManager::class)->name('leads');
    Route::get('/clients', CrmClientsManager::class)->name('clients');
    Route::get('/calls', CallLogsManager::class)->name('calls');
    Route::get('/studio', BrowserStudio::class)->name('studio');
    Route::get('/settings', SettingsManager::class)->name('settings');

    Route::view('/profile', 'profile')->name('profile');

    // Browser Mic Voice Simulator AJAX endpoints
    Route::post('/studio/session/start', [BrowserVoiceController::class, 'start'])->name('studio.start');
    Route::post('/studio/session/{callLog}/turn', [BrowserVoiceController::class, 'turn'])->name('studio.turn');
    Route::post('/studio/session/{callLog}/stop', [BrowserVoiceController::class, 'stop'])->name('studio.stop');

    // Multi-Account Google Contacts OAuth 2.0 Flow
    Route::get('/google-contacts/connect', [GoogleContactsAuthController::class, 'connect'])->name('google-contacts.connect');
    Route::get('/google-contacts/callback', [GoogleContactsAuthController::class, 'callback'])->name('google-contacts.callback');

    // Git Self-Updater Diagnostic & Pull Routes
    Route::get('/git-info', [GitController::class, 'info'])->name('git.info');
    Route::post('/git-update', [GitController::class, 'update'])->name('git.update');
});

require __DIR__.'/auth.php';
