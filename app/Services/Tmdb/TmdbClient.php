<?php

namespace App\Services\Tmdb;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;

/**
 * Talks to The Movie Database (TMDB) API.
 *
 * @see https://developer.themoviedb.org/reference/search-tv
 */
class TmdbClient
{
    /**
     * The poster size used in search results: wide enough for a small thumbnail.
     */
    private const string POSTER_SIZE = 'w185';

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

    private function posterUrl(mixed $path): ?string
    {
        if (! is_string($path) || $path === '') {
            return null;
        }

        return rtrim($this->imageBaseUrl, '/').'/'.self::POSTER_SIZE.'/'.ltrim($path, '/');
    }
}
