<?php

use App\Http\Controllers\ShowSearchController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'Welcome')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::inertia('dashboard', 'Dashboard')->name('dashboard');

    Route::get('shows/search', ShowSearchController::class)->name('shows.search');
});

require __DIR__.'/settings.php';
