<?php

namespace App\Services\Tmdb;

use Carbon\CarbonImmutable;

/**
 * One episode of a season. Its description is not kept here: it is fetched
 * from TMDB only when it is wanted, see TmdbClient::episodeOverview().
 */
final readonly class TmdbEpisode
{
    public function __construct(
        public int $tmdbId,
        public int $number,
        public string $name,
        public ?CarbonImmutable $airDate,
    ) {}
}
