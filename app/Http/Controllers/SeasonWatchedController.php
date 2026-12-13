<?php

namespace App\Http\Controllers;

use App\Actions\Shows\MarkEpisodesWatched;
use App\Http\Controllers\Concerns\FindsArchivedShows;
use App\Http\Controllers\Concerns\ReportsEpisodesMarked;
use App\Http\Requests\Shows\MarkWatchedRequest;
use App\Models\MediaItem;
use Illuminate\Http\RedirectResponse;

/**
 * Marks every episode of a season as watched at once.
 */
class SeasonWatchedController extends Controller
{
    use FindsArchivedShows;
    use ReportsEpisodesMarked;

    public function __invoke(MarkWatchedRequest $request, MediaItem $show, MediaItem $season, MarkEpisodesWatched $mark): RedirectResponse
    {
        $this->ensureSeasonOf($request, $show, $season);

        $count = $mark(
            $request->user(),
            MediaItem::query()->select('id')->whereKey($season->id),
            $request->roughDate(),
        );

        $this->reportEpisodesMarked($count);

        return back();
    }
}
