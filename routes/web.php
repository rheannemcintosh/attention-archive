<?php

use App\Http\Controllers\ShowController;
use App\Http\Controllers\ShowSearchController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'Welcome')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::inertia('dashboard', 'Dashboard')->name('dashboard');

    Route::get('shows/search', ShowSearchController::class)->name('shows.search');
    Route::post('shows', [ShowController::class, 'store'])->name('shows.store');
    Route::get('shows/{show}', [ShowController::class, 'show'])->whereNumber('show')->name('shows.show');
    Route::get('shows/{show}/episodes/{episode}', [ShowController::class, 'episode'])->whereNumber(['show', 'episode'])->name('shows.episodes.show');
});

require __DIR__.'/settings.php';
