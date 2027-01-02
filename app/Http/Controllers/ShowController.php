<?php

namespace App\Http\Controllers;

use App\Actions\Shows\AddShow;
use App\Enums\MediaStatus;
use App\Enums\MediaType;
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
     * List the shows in the user's archive by name, all of them or only those
     * being watched, finished or dropped.
     */
    public function index(Request $request): Response
    {
        $status = $request->enum('status', MediaStatus::class);

        if ($status === MediaStatus::Planned) {
            $status = null;
        }

        $shows = MediaLog::query()
            ->whereBelongsTo($request->user())
            ->whereRelation('mediaItem', 'type', MediaType::Show)
            ->when($status, fn ($query) => $query->where('status', $status))
            ->with('mediaItem')
            ->get()
            ->sortBy(fn (MediaLog $log) => $log->mediaItem->title, SORT_NATURAL | SORT_FLAG_CASE)
            ->map(fn (MediaLog $log) => [
                'id' => $log->mediaItem->id,
                'title' => $log->mediaItem->title,
                'firstAirYear' => $log->mediaItem->released_on?->year,
                'status' => $this->status($log),
            ])
            ->values()
            ->all();

        return Inertia::render('shows/Index', [
            'shows' => $shows,
            'status' => $status?->value,
        ]);
    }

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
            ->whereIn('media_item_id', $show->episodes()->select('id'))
            ->get()
            ->keyBy('media_item_id');

        $log = MediaLog::query()->whereBelongsTo($request->user())->whereBelongsTo($show)->firstOrFail();

        $seasonReactions = MediaLog::query()
            ->whereBelongsTo($request->user())
            ->whereIn('media_item_id', $show->children()->select('id'))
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
                'reaction' => $seasonReactions->get($season->id)?->reaction?->value,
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
                'status' => $this->status($log),
                'reaction' => $log->reaction?->value,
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
     * Where the user is with a show, and when they started it and finished or
     * dropped it. A date is null when it was never given.
     *
     * @return array{value: string, started: array{precision: string, date: string|null}|null, finished: array{precision: string, date: string|null}|null}
     */
    private function status(MediaLog $log): array
    {
        return [
            'value' => $log->status->value,
            'started' => $log->started?->toArray(),
            'finished' => $log->finished?->toArray(),
        ];
    }

    /**
     * When an episode was watched, as its date's precision and its date, and
     * the user's reaction to it, or null when it hasn't been watched.
     *
     * @return array{precision: string, date: string|null, reaction: string|null}|null
     */
    private function watched(?MediaLog $log): ?array
    {
        if ($log === null) {
            return null;
        }

        return [
            ...($log->finished ?? RoughDate::unknown())->toArray(),
            'reaction' => $log->reaction?->value,
        ];
    }
}
