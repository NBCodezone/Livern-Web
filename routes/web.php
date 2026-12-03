<?php

use App\Http\Controllers\AdminController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\HouseholdController;
use App\Http\Controllers\NamiConsoleController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'home')->name('home');

Route::middleware('guest')->group(function (): void {
    Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:6,1');
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:8,1');
    Route::get('/forgot-password', [AuthController::class, 'showForgotPassword'])->name('password.request');
    Route::post('/forgot-password', [AuthController::class, 'sendResetLink'])->middleware('throttle:3,1')->name('password.email');
    Route::get('/reset-password/{token}', [AuthController::class, 'showResetPassword'])->name('password.reset');
    Route::post('/reset-password', [AuthController::class, 'resetPassword'])->middleware('throttle:6,1')->name('password.update');
});

Route::get('/invitations/{token}', [HouseholdController::class, 'invitation'])->name('invitations.show');
Route::get('/email/verify/{id}/{hash}', [AuthController::class, 'verifyEmail'])
    ->middleware(['signed', 'throttle:6,1'])->name('verification.verify');

Route::middleware('auth')->group(function (): void {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::get('/email/verify', [AuthController::class, 'verificationNotice'])->name('verification.notice');
    Route::post('/email/verification-notification', [AuthController::class, 'resendVerification'])
        ->middleware('throttle:6,1')->name('verification.send');
    Route::post('/invitations/{token}', [HouseholdController::class, 'acceptInvitation'])
        ->middleware('verified')->name('invitations.accept');

    Route::middleware('verified')->group(function (): void {
        Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
        Route::get('/households/create', [HouseholdController::class, 'create'])->name('households.create');
        Route::post('/households', [HouseholdController::class, 'store'])->name('households.store');
        Route::get('/households', [HouseholdController::class, 'index'])->name('households.index');
        Route::get('/households/{household}', [HouseholdController::class, 'show'])
            ->middleware('household.member')->name('households.show');
        Route::get('/households/{household}/summary', [DashboardController::class, 'dailySummary'])
            ->middleware('household.member')->name('households.summary');
        Route::post('/households/{household}/invitations', [HouseholdController::class, 'invite'])
            ->middleware('household.member')->name('households.invite');
        Route::post('/households/{household}/alerts', [HouseholdController::class, 'saveAlerts'])
            ->middleware('household.member')->name('households.alerts');
        Route::post('/households/{household}/nami', [HouseholdController::class, 'linkNami'])
            ->middleware('household.member')->name('households.nami.link');
        Route::post('/households/{household}/live', [HouseholdController::class, 'live'])
            ->middleware(['household.member', 'throttle:120,1'])->name('households.nami.live');
        Route::post('/households/{household}/nami/auto-sync', [HouseholdController::class, 'autoSync'])
            ->middleware(['household.member', 'throttle:30,1'])->name('households.nami.auto-sync');
        Route::post('/households/{household}/nami/sync', [HouseholdController::class, 'syncNami'])
            ->middleware('household.member')->name('households.nami.sync');
        Route::middleware('super.admin')->prefix('super-admin')->group(function (): void {
            Route::get('/nami', [NamiConsoleController::class, 'show'])->name('super-admin.nami');
            Route::match(['GET', 'POST', 'PUT', 'PATCH', 'DELETE'], '/nami/proxy', [NamiConsoleController::class, 'proxy'])
                ->middleware('throttle:120,1')->name('super-admin.nami.proxy');
        });

        Route::middleware('staff')->prefix('admin')->group(function (): void {
            Route::get('/', [AdminController::class, 'index'])->name('admin.index');
            Route::post('/places', [AdminController::class, 'storePlace'])->name('admin.places.store');
            Route::patch('/places/{registration}', [AdminController::class, 'assignPlace'])->name('admin.places.assign');
            Route::delete('/places/{registration}', [AdminController::class, 'destroyPlace'])->name('admin.places.destroy');
        });
    });
});
