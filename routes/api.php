<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\HouseholdController;
use App\Http\Controllers\Api\V1\PushTokenController;
use App\Http\Controllers\NamiWebhookController;
use Illuminate\Support\Facades\Route;

Route::post('/nami/webhook', NamiWebhookController::class)
    ->middleware('throttle:120,1')
    ->name('api.nami.webhook');

// Mobile app API. Authenticate with "Authorization: Bearer <token>" from /auth/login.
Route::prefix('v1')->name('api.v1.')->group(function (): void {
    Route::post('/auth/register', [AuthController::class, 'register'])->middleware('throttle:6,1')->name('register');
    Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:8,1')->name('login');
    Route::post('/auth/forgot-password', [AuthController::class, 'forgotPassword'])->middleware('throttle:3,1')->name('password.email');

    Route::middleware('auth:sanctum')->group(function (): void {
        Route::post('/auth/logout', [AuthController::class, 'logout'])->name('logout');
        Route::get('/auth/me', [AuthController::class, 'me'])->name('me');
        Route::post('/auth/email/resend', [AuthController::class, 'resendVerification'])->middleware('throttle:6,1')->name('verification.send');

        Route::post('/push-tokens', [PushTokenController::class, 'store'])->name('push-tokens.store');
        Route::delete('/push-tokens', [PushTokenController::class, 'destroy'])->name('push-tokens.destroy');

        Route::middleware('verified')->group(function (): void {
            Route::get('/households', [HouseholdController::class, 'index'])->name('households.index');
            Route::post('/households', [HouseholdController::class, 'store'])->name('households.store');
            Route::post('/invitations/{token}/accept', [HouseholdController::class, 'acceptInvitation'])->name('invitations.accept');

            Route::middleware('household.member')->prefix('households/{household}')->name('households.')->group(function (): void {
                Route::get('/', [HouseholdController::class, 'show'])->name('show');
                Route::get('/events', [HouseholdController::class, 'events'])->name('events');
                Route::get('/summary', [HouseholdController::class, 'summary'])->name('summary');
                Route::get('/activity', [HouseholdController::class, 'activity'])->name('activity');
                Route::get('/timeline', [HouseholdController::class, 'timeline'])->name('timeline');
                Route::post('/sync', [HouseholdController::class, 'sync'])->middleware('throttle:30,1')->name('sync');
                Route::post('/live', [HouseholdController::class, 'live'])->middleware('throttle:60,1')->name('live');
                Route::get('/nami/places', [HouseholdController::class, 'namiPlaces'])->name('nami.places');
                Route::post('/nami', [HouseholdController::class, 'linkNami'])->middleware('throttle:10,1')->name('nami.link');
                Route::post('/nami/create', [HouseholdController::class, 'createNamiPlace'])->middleware('throttle:5,1')->name('nami.create');
                Route::post('/nami/pairing-link', [HouseholdController::class, 'pairingLink'])->middleware('throttle:10,1')->name('nami.pair');
                Route::get('/insights', [HouseholdController::class, 'insights'])->name('insights');
                Route::get('/alerts', [HouseholdController::class, 'alerts'])->name('alerts');
                Route::get('/alert-rules', [HouseholdController::class, 'alertRules'])->name('alert-rules');
                Route::put('/alert-rules', [HouseholdController::class, 'updateAlertRules'])->name('alert-rules.update');
                Route::post('/invitations', [HouseholdController::class, 'invite'])->name('invite');
            });
        });
    });
});
