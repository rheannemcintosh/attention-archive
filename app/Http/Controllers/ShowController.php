<?php

namespace App\Http\Controllers;

use App\Actions\Shows\AddShow;
use App\Enums\MediaStatus;
use App\Http\Controllers\Concerns\FindsArchivedShows;
use App\Models\MediaItem;
use App\Models\MediaLog;
use App\Services\Tmdb\TmdbClient;
use App\Services\Tmdb\TmdbUnavailableException;
use App\Support\RoughDate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;

class ShowController extends Controller
{
    use FindsArchivedShows;

    /**
     * Add a show from TMDB to the user's archive, with its seasons and
     * episodes, and open its page.
     */
    public function store(Request $request, AddShow $addShow): RedirectResponse
    {
        $validated = $request->validate([
            'tmdb_id' => ['required', 'integer', 'min:1'],
        ]);

        try {
            $show = $addShow($request->user(), (int) $validated['tmdb_id']);
        } catch (TmdbUnavailableException $e) {
            Log::warning('Adding a TV show failed', ['tmdb_id' => $validated['tmdb_id'], 'exception' => $e]);

            Inertia::flash('toast', ['type' => 'error', 'message' => __('We couldn\'t add that show right now. Please try again later.')]);

            return back();
        }

        return to_route('shows.show', $show);
    }

    /**
     * Show a show in the user's archive, with its seasons and their episodes.
     * Seasons are in order with the specials last, and episodes in order.
     */
    public function show(Request $request, MediaItem $show): Response
    {
        $this->ensureInArchive($request, $show);

        $show->load(['children.children' => fn ($query) => $query->orderBy('number')->orderBy('id')]);

        // The user's finished logs for this show's episodes, found through
        // subqueries so a long-running show doesn't need thousands of IDs.
        $watched = MediaLog::query()
            ->where('user_id', $request->user()->id)
            ->where('status', MediaStatus::Finished)
            ->whereIn('media_item_id', MediaItem::query()->select('id')->whereIn(
                'parent_id',
                MediaItem::query()->select('id')->where('parent_id', $show->id),
            ))
            ->get()
            ->keyBy('media_item_id');

        $seasons = $show->children
            ->sortBy([
                fn (MediaItem $a, MediaItem $b) => ($a->number === 0) <=> ($b->number === 0),
                fn (MediaItem $a, MediaItem $b) => $a->number <=> $b->number,
                fn (MediaItem $a, MediaItem $b) => $a->id <=> $b->id,
            ])
            ->map(fn (MediaItem $season) => [
                'id' => $season->id,
                'number' => $season->number,
                'title' => $season->title,
                'watchedCount' => $season->children->filter(fn (MediaItem $episode) => $watched->has($episode->id))->count(),
                'episodes' => $season->children->map(fn (MediaItem $episode) => [
                    'id' => $episode->id,
                    'number' => $episode->number,
                    'title' => $episode->title,
                    'releasedOn' => $episode->released_on?->toDateString(),
                    'watched' => $this->watched($watched->get($episode->id)),
                ])->values()->all(),
            ])
            ->values()
            ->all();

        return Inertia::render('shows/Show', [
            'show' => [
                'id' => $show->id,
                'title' => $show->title,
                'firstAirYear' => $show->released_on?->year,
                'imdbUrl' => $show->imdb_id === null ? null : 'https://www.imdb.com/title/'.rawurlencode($show->imdb_id).'/',
            ],
            'seasons' => $seasons,
        ]);
    }

    /**
     * An episode's description, fetched from TMDB when it is wanted rather
     * than kept in the archive.
     */
    public function episode(Request $request, MediaItem $show, MediaItem $episode, TmdbClient $tmdb): JsonResponse
    {
        $season = $this->ensureEpisodeOf($request, $show, $episode);

        abort_if($show->tmdb_id === null || $season->number === null || $episode->number === null, 404);

        try {
            $overview = $tmdb->episodeOverview($show->tmdb_id, $season->number, $episode->number);
        } catch (TmdbUnavailableException $e) {
            Log::warning('Fetching an episode description failed', ['episode_id' => $episode->id, 'exception' => $e]);

            return response()->json(['overview' => null, 'unavailable' => true]);
        }

        return response()->json(['overview' => $overview, 'unavailable' => false]);
    }

    /**
     * When an episode was watched, as its date's precision and its date, or
     * null when it hasn't been watched.
     *
     * @return array{precision: string, date: string|null, hasReaction: bool}|null
     */
    private function watched(?MediaLog $log): ?array
    {
        if ($log === null) {
            return null;
        }

        $finished = $log->finished ?? RoughDate::unknown();

        return [
            'precision' => $finished->precision->value,
            'date' => $finished->date?->toDateString(),
            'hasReaction' => $log->reaction !== null,
        ];
    }
}
