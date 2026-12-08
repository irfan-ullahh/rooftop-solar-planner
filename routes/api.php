<?php

use App\Http\Controllers\Api\DesignSessionController;
use App\Http\Controllers\Api\IrradianceController;
use App\Http\Controllers\Api\SolarProjectController;
use App\Http\Controllers\Api\SupabaseAuthController;
use Illuminate\Support\Facades\Route;

Route::get('/irradiance', [IrradianceController::class, 'show']);

Route::prefix('auth')->group(function (): void {
    Route::get('/me', [SupabaseAuthController::class, 'me']);
    Route::post('/supabase', [SupabaseAuthController::class, 'sync']);
    Route::post('/logout', [SupabaseAuthController::class, 'logout']);
});

Route::prefix('projects')->group(function (): void {
    Route::get('/', [SolarProjectController::class, 'index']);
    Route::get('/nearby', [SolarProjectController::class, 'nearby']);
    Route::post('/', [SolarProjectController::class, 'store'])->middleware('auth:sanctum');
    Route::match(['put', 'patch'], '/{solarProject}', [SolarProjectController::class, 'update'])->middleware('auth:sanctum');
    Route::delete('/{solarProject}', [SolarProjectController::class, 'destroy'])->middleware('auth:sanctum');
});

Route::prefix('sessions')->group(function (): void {
    Route::post('/', [DesignSessionController::class, 'store'])->middleware('throttle:20,1');
    Route::get('/{roomCode}', [DesignSessionController::class, 'show']);
});
