<?php

namespace App\Services\Tmdb;

use Carbon\CarbonImmutable;

/**
 * One season of a TV show. TMDB numbers specials as season 0.
 */
final readonly class TmdbSeason
{
    /**
     * @param  array<int, TmdbEpisode>  $episodes
     */
    public function __construct(
        public int $tmdbId,
        public int $number,
        public string $name,
        public ?CarbonImmutable $airDate,
        public array $episodes,
    ) {}
}
