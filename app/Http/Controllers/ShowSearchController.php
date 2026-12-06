<?php

namespace App\Http\Controllers;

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
     * Search TMDB for TV shows by name.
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

        $results = $shows->map(fn (TmdbShow $show) => [
            'tmdbId' => $show->tmdbId,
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
