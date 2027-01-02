<?php

use App\Http\Controllers\EpisodeWatchedController;
use App\Http\Controllers\ReactionController;
use App\Http\Controllers\SeasonWatchedController;
use App\Http\Controllers\ShowController;
use App\Http\Controllers\ShowSearchController;
use App\Http\Controllers\ShowStatusController;
use App\Http\Controllers\ShowWatchedController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'Welcome')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::inertia('dashboard', 'Dashboard')->name('dashboard');

    Route::get('reactions', [ReactionController::class, 'index'])->name('reactions.index');

    Route::get('shows', [ShowController::class, 'index'])->name('shows.index');
    Route::get('shows/search', ShowSearchController::class)->name('shows.search');
    Route::post('shows', [ShowController::class, 'store'])->name('shows.store');
    Route::get('shows/{show}', [ShowController::class, 'show'])->whereNumber('show')->name('shows.show');
    Route::put('shows/{show}/status', [ShowStatusController::class, 'update'])->whereNumber('show')->name('shows.status.update');
    Route::delete('shows/{show}/status', [ShowStatusController::class, 'destroy'])->whereNumber('show')->name('shows.status.destroy');
    Route::put('shows/{show}/started', [ShowStatusController::class, 'updateStarted'])->whereNumber('show')->name('shows.started.update');
    Route::put('shows/{show}/reactions/{item}', [ReactionController::class, 'update'])->whereNumber(['show', 'item'])->name('shows.reactions.update');
    Route::delete('shows/{show}/reactions/{item}', [ReactionController::class, 'destroy'])->whereNumber(['show', 'item'])->name('shows.reactions.destroy');
    Route::put('shows/{show}/watched', ShowWatchedController::class)->whereNumber('show')->name('shows.watched.update');
    Route::put('shows/{show}/seasons/{season}/watched', SeasonWatchedController::class)->whereNumber(['show', 'season'])->name('shows.seasons.watched.update');
    Route::get('shows/{show}/episodes/{episode}', [ShowController::class, 'episode'])->whereNumber(['show', 'episode'])->name('shows.episodes.show');
    Route::put('shows/{show}/episodes/{episode}/watched', [EpisodeWatchedController::class, 'update'])->whereNumber(['show', 'episode'])->name('shows.episodes.watched.update');
    Route::delete('shows/{show}/episodes/{episode}/watched', [EpisodeWatchedController::class, 'destroy'])->whereNumber(['show', 'episode'])->name('shows.episodes.watched.destroy');
});

require __DIR__.'/settings.php';
