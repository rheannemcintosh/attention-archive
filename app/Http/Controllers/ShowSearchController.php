<?php

namespace App\Http\Controllers;

use App\Enums\MediaType;
use App\Models\MediaItem;
use App\Services\Tmdb\TmdbClient;
use App\Services\Tmdb\TmdbShow;
use App\Services\Tmdb\TmdbUnavailableException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;

class ShowSearchController extends Controller
{
    /**
     * Search TMDB for TV shows by name. Searching never adds anything to the
     * archive; a show is added only when the user chooses it.
     */
    public function __invoke(Request $request, TmdbClient $tmdb): Response
    {
        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:200'],
        ]);

        $query = trim((string) ($validated['q'] ?? ''));

        if ($query === '') {
            return $this->render($query, results: null);
        }

        try {
            $shows = $tmdb->searchShows($query);
        } catch (TmdbUnavailableException $e) {
            Log::warning('TV show search failed', ['query' => $query, 'exception' => $e]);

            return $this->render($query, results: null, unavailable: true);
        }

        // Shows already in the user's archive link to their page instead of
        // being added again.
        $added = MediaItem::query()
            ->where('type', MediaType::Show)
            ->whereIn('tmdb_id', $shows->map(fn (TmdbShow $show) => $show->tmdbId)->all())
            ->whereHas('logs', fn ($query) => $query->where('user_id', $request->user()->id))
            ->pluck('id', 'tmdb_id');

        $results = $shows->map(fn (TmdbShow $show) => [
            'tmdbId' => $show->tmdbId,
            'addedShowId' => $added->get($show->tmdbId),
            'name' => $show->name,
            'firstAirYear' => $show->firstAirYear,
            'posterUrl' => $show->posterUrl,
            'overview' => $show->overview,
        ])->all();

        return $this->render($query, $results);
    }

    /**
     * @param  array<int, array<string, mixed>>|null  $results
     */
    private function render(string $query, ?array $results, bool $unavailable = false): Response
    {
        return Inertia::render('shows/Search', [
            'query' => $query,
            'results' => $results,
            'unavailable' => $unavailable,
        ]);
    }
}
