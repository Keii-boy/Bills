<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\TransactionController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    return Inertia::render('welcome');
})->name('home');

Route::middleware(['auth'])->group(function () {
    // HandleInertiaRequests applies Cache-Control: no-store, private to every web response.
    Route::get('dashboard', DashboardController::class)->name('dashboard');

    Route::resource('accounts', AccountController::class)->only(['index', 'create', 'store', 'show']);

    // The account comes only from the URL and is looked up among the signed-in user's own accounts.
    Route::resource('accounts.transactions', TransactionController::class)->only(['create', 'store', 'edit', 'update', 'destroy']);

    // The one-time starter page after the first account (Phase 6.3). Registered before the resource so "setup" is never
    // read as a category id.
    Route::get('categories/setup', [CategoryController::class, 'setup'])->name('categories.setup');
    Route::post('categories/setup', [CategoryController::class, 'storeSetup'])->name('categories.setup.store');

    // A category is looked up only among the signed-in user's own categories. Categories are archived, never deleted.
    Route::resource('categories', CategoryController::class)->only(['index', 'create', 'store', 'edit', 'update']);
    Route::patch('categories/{category}/archive', [CategoryController::class, 'archive'])->name('categories.archive');
    Route::patch('categories/{category}/restore', [CategoryController::class, 'restore'])->name('categories.restore');
});

require __DIR__.'/settings.php';
require __DIR__.'/auth.php';
