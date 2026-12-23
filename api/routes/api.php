<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BridgeController;
use App\Http\Controllers\Api\CallApiController;
use Illuminate\Support\Facades\Route;

// Public Sanctum Token Auth (Email or Mobile)
Route::post('/login', [AuthController::class, 'login']);

// Hardware USB Voice Worker Bridge Endpoints (Token Authenticated)
Route::prefix('bridge')->group(function () {
    Route::post('/heartbeat', [BridgeController::class, 'heartbeat']);
    Route::post('/calls/inbound', [BridgeController::class, 'registerInbound']);
    Route::post('/calls/{callLog}/event', [BridgeController::class, 'callEvent']);
    Route::post('/calls/{callLog}/recording', [BridgeController::class, 'uploadRecording']);
});

// Authenticated Sanctum API Endpoints (for external apps like TurfBooking or Flutter)
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/user', [AuthController::class, 'user']);
    Route::post('/logout', [AuthController::class, 'logout']);

    Route::get('/agents', [CallApiController::class, 'agents']);
    Route::get('/calls', [CallApiController::class, 'index']);
    Route::post('/calls', [CallApiController::class, 'store']);
    Route::post('/calls/{callLog}/hangup', [CallApiController::class, 'hangup']);
});
