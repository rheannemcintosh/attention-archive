<?php

namespace App\Services\Tmdb;

/**
 * A TV show as TMDB describes it in search results.
 */
final readonly class TmdbShow
{
    public function __construct(
        public int $tmdbId,
        public string $name,
        public ?int $firstAirYear,
        public ?string $posterUrl,
        public ?string $overview,
    ) {}
}
