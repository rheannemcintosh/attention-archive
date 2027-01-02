<?php

namespace App\Http\Controllers;

use App\Actions\Shows\TrackShowProgress;
use App\Enums\MediaStatus;
use App\Http\Controllers\Concerns\FindsArchivedShows;
use App\Http\Requests\Shows\MarkWatchedRequest;
use App\Models\MediaItem;
use App\Models\MediaLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Marks an episode as watched, changes when it was watched, or unmarks it.
 * An episode is watched when the user has a finished log for it, and when
 * it was watched is that log's finish date.
 */
class EpisodeWatchedController extends Controller
{
    use FindsArchivedShows;

    /**
     * Mark the episode as watched, or change when it was watched.
     */
    public function update(MarkWatchedRequest $request, MediaItem $show, MediaItem $episode, TrackShowProgress $track): RedirectResponse
    {
        $this->ensureEpisodeOf($request, $show, $episode);

        $when = $request->roughDate();

        $track($request->user(), $show, $when, fn () => MediaLog::updateOrCreate(
            ['user_id' => $request->user()->id, 'media_item_id' => $episode->id],
            ['status' => MediaStatus::Finished, 'finished' => $when],
        ));

        return back();
    }

    /**
     * Unmark the episode, removing its log and so any reaction to it.
     */
    public function destroy(Request $request, MediaItem $show, MediaItem $episode): RedirectResponse
    {
        $this->ensureEpisodeOf($request, $show, $episode);

        MediaLog::query()
            ->where('user_id', $request->user()->id)
            ->where('media_item_id', $episode->id)
            ->delete();

        return back();
    }
}
