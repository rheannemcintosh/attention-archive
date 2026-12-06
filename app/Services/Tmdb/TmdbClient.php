<?php

namespace App\Services\Tmdb;

use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;

/**
 * Talks to The Movie Database (TMDB) API.
 *
 * @see https://developer.themoviedb.org/reference/search-tv
 * @see https://developer.themoviedb.org/reference/tv-series-details
 * @see https://developer.themoviedb.org/reference/tv-episode-details
 */
class TmdbClient
{
    /**
     * The poster size used in search results: wide enough for a small thumbnail.
     */
    private const string POSTER_SIZE = 'w185';

    /**
     * The most extra responses TMDB will add to one request through
     * append_to_response, used to fetch many seasons at once.
     */
    private const int MAX_APPENDED = 20;

    public function __construct(
        private readonly ?string $token,
        private readonly string $baseUrl,
        private readonly string $imageBaseUrl,
    ) {}

    /**
     * Search TMDB's TV shows by name. Only TV shows are searched, never movies
     * or people. Returns the first page of results, in TMDB's order.
     *
     * @return Collection<int, TmdbShow>
     *
     * @throws TmdbUnavailableException
     */
    public function searchShows(string $query): Collection
    {
        $results = $this->get('search/tv', [
            'query' => $query,
            'include_adult' => 'false',
            'page' => 1,
        ])['results'] ?? null;

        if (! is_array($results)) {
            throw new TmdbUnavailableException('TMDB sent back search results we could not read.');
        }

        return collect($results)
            ->filter(fn (mixed $result) => is_array($result) && isset($result['id'], $result['name']))
            ->map(fn (array $result) => new TmdbShow(
                tmdbId: (int) $result['id'],
                name: (string) $result['name'],
                firstAirYear: $this->year($result['first_air_date'] ?? null),
                posterUrl: $this->posterUrl($result['poster_path'] ?? null),
                overview: filled($result['overview'] ?? null) ? (string) $result['overview'] : null,
            ))
            ->values();
    }

    /**
     * Fetch a TV show with all of its seasons, specials included, and every
     * episode in them. Seasons are fetched up to twenty at a time.
     *
     * @throws TmdbUnavailableException
     */
    public function showDetails(int $tmdbId): TmdbShowDetails
    {
        $show = $this->get("tv/{$tmdbId}", ['append_to_response' => 'external_ids']);

        if (! isset($show['id'], $show['name']) || ! is_array($show['seasons'] ?? null)) {
            throw new TmdbUnavailableException("TMDB sent back details for show {$tmdbId} we could not read.");
        }

        // The show lists its seasons with their IDs. A season fetched through
        // append_to_response has no numeric ID of its own, so the ID is taken
        // from here.
        $seasonIds = collect($show['seasons'])
            ->filter(fn (mixed $season) => is_array($season) && isset($season['id'], $season['season_number']))
            ->mapWithKeys(fn (array $season) => [(int) $season['season_number'] => (int) $season['id']]);

        $seasons = $seasonIds
            ->keys()
            ->chunk(self::MAX_APPENDED)
            ->flatMap(function (Collection $numbers) use ($tmdbId, $seasonIds) {
                $response = $this->get("tv/{$tmdbId}", [
                    'append_to_response' => $numbers->map(fn (int $number) => "season/{$number}")->implode(','),
                ]);

                return $numbers->map(fn (int $number) => $this->season($response["season/{$number}"] ?? null, $tmdbId, $number, $seasonIds[$number]));
            })
            ->values()
            ->all();

        $imdbId = $show['external_ids']['imdb_id'] ?? null;

        return new TmdbShowDetails(
            tmdbId: (int) $show['id'],
            name: (string) $show['name'],
            firstAirDate: $this->date($show['first_air_date'] ?? null),
            imdbId: is_string($imdbId) && $imdbId !== '' ? $imdbId : null,
            seasons: $seasons,
        );
    }

    /**
     * Fetch the description of one episode, or null when TMDB has none.
     *
     * @throws TmdbUnavailableException
     */
    public function episodeOverview(int $showTmdbId, int $seasonNumber, int $episodeNumber): ?string
    {
        $episode = $this->get("tv/{$showTmdbId}/season/{$seasonNumber}/episode/{$episodeNumber}", []);
        $overview = $episode['overview'] ?? null;

        return is_string($overview) && trim($overview) !== '' ? $overview : null;
    }

    /**
     * @throws TmdbUnavailableException
     */
    private function season(mixed $season, int $showTmdbId, int $number, int $seasonTmdbId): TmdbSeason
    {
        if (! is_array($season) || ! is_array($season['episodes'] ?? null)) {
            throw new TmdbUnavailableException("TMDB sent back season {$number} of show {$showTmdbId} we could not read.");
        }

        $episodes = collect($season['episodes'])
            ->filter(fn (mixed $episode) => is_array($episode) && isset($episode['id'], $episode['episode_number']))
            ->map(fn (array $episode) => new TmdbEpisode(
                tmdbId: (int) $episode['id'],
                number: (int) $episode['episode_number'],
                name: filled($episode['name'] ?? null) ? (string) $episode['name'] : "Episode {$episode['episode_number']}",
                airDate: $this->date($episode['air_date'] ?? null),
            ))
            ->values()
            ->all();

        return new TmdbSeason(
            tmdbId: $seasonTmdbId,
            number: $number,
            name: filled($season['name'] ?? null) ? (string) $season['name'] : ($number === 0 ? 'Specials' : "Season {$number}"),
            airDate: $this->date($season['air_date'] ?? null),
            episodes: $episodes,
        );
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<mixed>
     *
     * @throws TmdbUnavailableException
     */
    private function get(string $path, array $query): array
    {
        if (blank($this->token)) {
            throw new TmdbUnavailableException('No TMDB token is set. Set TMDB_TOKEN in the environment.');
        }

        try {
            $json = $this->request()->get($path, $query)->throw()->json();
        } catch (ConnectionException|RequestException $e) {
            throw new TmdbUnavailableException("TMDB request to {$path} failed: {$e->getMessage()}", previous: $e);
        }

        if (! is_array($json)) {
            throw new TmdbUnavailableException("TMDB sent back a response to {$path} that was not JSON.");
        }

        return $json;
    }

    private function request(): PendingRequest
    {
        return Http::baseUrl($this->baseUrl)
            ->withToken((string) $this->token)
            ->acceptJson()
            ->connectTimeout(5)
            ->timeout(10);
    }

    /**
     * TMDB gives dates as YYYY-MM-DD, or an empty string when it doesn't know.
     */
    private function year(mixed $date): ?int
    {
        if (! is_string($date) || preg_match('/^(\d{4})-/', $date, $matches) !== 1) {
            return null;
        }

        return (int) $matches[1];
    }

    /**
     * TMDB gives dates as YYYY-MM-DD, or an empty string or null when it doesn't know.
     */
    private function date(mixed $date): ?CarbonImmutable
    {
        if (! is_string($date) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1) {
            return null;
        }

        return CarbonImmutable::createFromFormat('!Y-m-d', $date) ?: null;
    }

    private function posterUrl(mixed $path): ?string
    {
        if (! is_string($path) || $path === '') {
            return null;
        }

        return rtrim($this->imageBaseUrl, '/').'/'.self::POSTER_SIZE.'/'.ltrim($path, '/');
    }
}
