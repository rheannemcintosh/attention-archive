<?php

namespace App\Services\Tmdb;

use Carbon\CarbonImmutable;

/**
 * A TV show as TMDB describes it on its own page, with all of its seasons and
 * their episodes.
 */
final readonly class TmdbShowDetails
{
    /**
     * @param  array<int, TmdbSeason>  $seasons
     */
    public function __construct(
        public int $tmdbId,
        public string $name,
        public ?CarbonImmutable $firstAirDate,
        public ?string $imdbId,
        public array $seasons,
    ) {}
}
