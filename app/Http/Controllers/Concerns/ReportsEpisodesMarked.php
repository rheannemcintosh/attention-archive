<?php

namespace App\Http\Controllers\Concerns;

use Inertia\Inertia;

trait ReportsEpisodesMarked
{
    /**
     * Tell the user how many episodes were marked as watched.
     */
    private function reportEpisodesMarked(int $count): void
    {
        Inertia::flash('toast', $count === 0
            ? ['type' => 'info', 'message' => __('There were no unwatched episodes to mark.')]
            : ['type' => 'success', 'message' => trans_choice('Marked :count episode as watched.|Marked :count episodes as watched.', $count)],
        );
    }
}
