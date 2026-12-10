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

    // Categories are archived instead of deleted, so records that later reference a category keep working.
    Route::resource('categories', CategoryController::class)->only(['index', 'create', 'store', 'edit', 'update']);

    // The account comes only from the URL and is looked up among the signed-in user's own accounts.
    Route::resource('accounts.transactions', TransactionController::class)->only(['create', 'store', 'edit', 'update', 'destroy']);
});

require __DIR__.'/settings.php';
require __DIR__.'/auth.php';
