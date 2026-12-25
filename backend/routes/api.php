<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\TicketController;
use App\Http\Controllers\Api\TicketMessageController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::post('/login', [AuthController::class, 'login'])
        ->middleware('throttle:5,1');
});

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/user', [AuthController::class, 'user']);

    Route::get('/realtime/config', function () {
        return response()->json([
            'key' => config('broadcasting.connections.reverb.key'),
            'host' => env('REVERB_PUBLIC_HOST', 'localhost'),
            'port' => (int) env('REVERB_PUBLIC_PORT', 8080),
            'scheme' => env('REVERB_PUBLIC_SCHEME', 'http'),
        ]);
    });

    Route::get('/tickets', [TicketController::class, 'index'])
        ->middleware('throttle:120,1');

    Route::post('/tickets', [TicketController::class, 'store'])
        ->middleware('throttle:10,1');

    Route::get('/tickets/{ticket}', [TicketController::class, 'show']);

    Route::get(
        '/tickets/{ticket}/messages',
        [TicketMessageController::class, 'index']
    )->middleware('throttle:120,1');

    Route::post(
        '/tickets/{ticket}/messages',
        [TicketMessageController::class, 'store']
    )->middleware('throttle:60,1');

    Route::patch('/tickets/{ticket}/close', [TicketController::class, 'close'])
        ->middleware('throttle:30,1');

    Route::patch('/tickets/{ticket}/reopen', [TicketController::class, 'reopen'])
        ->middleware('throttle:30,1');

    Route::patch('/tickets/{ticket}/archive', [TicketController::class, 'archive'])
        ->middleware('throttle:30,1');

    Route::patch('/tickets/{ticket}/restore', [TicketController::class, 'restore'])
        ->middleware('throttle:30,1');
});
