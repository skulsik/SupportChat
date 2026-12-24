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

    Route::get('/tickets', [TicketController::class, 'index']);
    Route::post('/tickets', [TicketController::class, 'store']);
    Route::get('/tickets/{ticket}', [TicketController::class, 'show']);

    Route::patch('/tickets/{ticket}/close', [TicketController::class, 'close']);
    Route::patch('/tickets/{ticket}/reopen', [TicketController::class, 'reopen']);
    Route::patch('/tickets/{ticket}/archive', [TicketController::class, 'archive']);
    Route::patch('/tickets/{ticket}/restore', [TicketController::class, 'restore']);

    Route::post(
        '/tickets/{ticket}/messages',
        [TicketMessageController::class, 'store']
    )->middleware('throttle:60,1');
});
