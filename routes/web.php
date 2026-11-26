<?php

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function (Request $request) {
    $user = $request->user();

    if (! $user || ! $user->is_active) {
        return redirect('/login');
    }

    return redirect($user->dashboardPath());
});

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('/login', [AuthenticatedSessionController::class, 'store']);
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');

    Route::get('/kasir', fn () => Inertia::render('Cashier/Dashboard'))
        ->middleware('role.cashier_or_owner')
        ->name('cashier.dashboard');

    Route::get('/owner/dashboard', fn () => Inertia::render('Owner/Dashboard'))
        ->middleware('role.owner')
        ->name('owner.dashboard');
});
