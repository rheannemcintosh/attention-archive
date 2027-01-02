<?php

namespace App\Http\Controllers;

use App\Actions\Shows\MarkEpisodesWatched;
use App\Actions\Shows\TrackShowProgress;
use App\Http\Controllers\Concerns\FindsArchivedShows;
use App\Http\Controllers\Concerns\ReportsEpisodesMarked;
use App\Http\Requests\Shows\MarkShowWatchedRequest;
use App\Models\MediaItem;
use Illuminate\Http\RedirectResponse;

/**
 * Marks every episode of a show as watched at once, leaving out the specials
 * unless they're asked for.
 */
class ShowWatchedController extends Controller
{
    use FindsArchivedShows;
    use ReportsEpisodesMarked;

    public function __invoke(MarkShowWatchedRequest $request, MediaItem $show, MarkEpisodesWatched $mark, TrackShowProgress $track): RedirectResponse
    {
        $this->ensureInArchive($request, $show);

        $seasons = MediaItem::query()->select('id')->where('parent_id', $show->id);

        if (! $request->boolean('include_specials')) {
            // Specials are season 0 on TMDB.
            $seasons->where(fn ($query) => $query->whereNull('number')->orWhere('number', '!=', 0));
        }

        $when = $request->roughDate();

        $this->reportEpisodesMarked($track(
            $request->user(),
            $show,
            $when,
            fn () => $mark($request->user(), $seasons, $when),
        ));

        return back();
    }
}
