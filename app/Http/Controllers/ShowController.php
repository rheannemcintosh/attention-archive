<?php

namespace App\Http\Controllers;

use App\Actions\Shows\AddShow;
use App\Enums\MediaType;
use App\Models\MediaItem;
use App\Services\Tmdb\TmdbClient;
use App\Services\Tmdb\TmdbUnavailableException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;

class ShowController extends Controller
{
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
                'episodes' => $season->children->map(fn (MediaItem $episode) => [
                    'id' => $episode->id,
                    'number' => $episode->number,
                    'title' => $episode->title,
                    'releasedOn' => $episode->released_on?->toDateString(),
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
        $this->ensureInArchive($request, $show);

        $season = $episode->parent;

        abort_unless(
            $episode->type === MediaType::Episode && $season?->parent_id === $show->id,
            404,
        );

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
     * Only shows the user has added can be opened, and only shows at all.
     */
    private function ensureInArchive(Request $request, MediaItem $show): void
    {
        abort_unless(
            $show->type === MediaType::Show && $show->logs()->where('user_id', $request->user()->id)->exists(),
            404,
        );
    }
}
