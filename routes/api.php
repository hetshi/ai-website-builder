<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\WebsiteController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| AI Website Builder — API Routes
|--------------------------------------------------------------------------
|
| All routes are prefixed with /api (set in bootstrap/app.php or RouteServiceProvider)
|
| Auth:       /api/auth/*
| Websites:   /api/websites/*
| History:    /api/generation-history/*
| Status:     /api/rate-limit-status
|
*/

// ─── Public Routes (no auth required) ────────────────────────────────────────

Route::prefix('auth')->group(function () {
    Route::post('/register', [AuthController::class, 'register']);
    Route::post('/login',    [AuthController::class, 'login']);
});

// Health check
Route::get('/health', fn () => response()->json([
    'status'    => 'ok',
    'service'   => 'AI Website Builder API',
    'timestamp' => now()->toIso8601String(),
]));

// ─── Protected Routes (Sanctum auth required) ─────────────────────────────────

Route::middleware('auth:sanctum')->group(function () {

    // Auth
    Route::post('/auth/logout', [AuthController::class, 'logout']);
    Route::get('/auth/me',      [AuthController::class, 'me']);

    // ── Website CRUD ──────────────────────────────────────────────────────────
    Route::prefix('websites')->group(function () {

        // Generate (AI-powered)
        Route::post('/generate', [WebsiteController::class, 'generate']);

        // CRUD
        Route::get('/',          [WebsiteController::class, 'index']);    // GET  /api/websites?page=1&per_page=10&status=active&search=...
        Route::get('/{id}',      [WebsiteController::class, 'show']);     // GET  /api/websites/{id}
        Route::put('/{id}',      [WebsiteController::class, 'update']);   // PUT  /api/websites/{id}
        Route::delete('/{id}',   [WebsiteController::class, 'destroy']);  // DELETE /api/websites/{id}
        Route::post('/{id}/restore', [WebsiteController::class, 'restore']); // POST /api/websites/{id}/restore
    });

    // ── Generation History (Prompt + Response Log) ────────────────────────────
    Route::prefix('generation-history')->group(function () {
        Route::get('/',           [WebsiteController::class, 'generationHistory']);      // GET /api/generation-history
        Route::get('/{id}/full',  [WebsiteController::class, 'generationHistoryDetail']); // GET /api/generation-history/{id}/full
    });

    // ── Rate Limit Status ──────────────────────────────────────────────────────
    Route::get('/rate-limit-status', [WebsiteController::class, 'rateLimitStatus']); // GET /api/rate-limit-status
});
