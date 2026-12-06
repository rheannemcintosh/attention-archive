<?php

namespace App\Services\Tmdb;

use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Stands in for TMDB when TMDB_FAKE=true, so search can be tried locally with
 * no token and no network. It knows a handful of shows that cover each case
 * the search page handles:
 *
 *  - "office" finds two shows called The Office, told apart by year and poster.
 *  - "severance" finds Severance.
 *  - "pilot" finds a show with no known air date or poster.
 *  - "offline" acts as if TMDB can't be reached.
 *  - Anything else finds nothing.
 *
 * Never bound in production: see AppServiceProvider.
 */
class FakeTmdbClient extends TmdbClient
{
    /**
     * The query that makes the fake act as if TMDB can't be reached.
     */
    public const string OFFLINE_QUERY = 'offline';

    public function __construct()
    {
        parent::__construct(token: null, baseUrl: '', imageBaseUrl: '');
    }

    public function searchShows(string $query): Collection
    {
        if (Str::lower(trim($query)) === self::OFFLINE_QUERY) {
            throw new TmdbUnavailableException('The fake TMDB was asked to act offline.');
        }

        $needle = Str::lower(trim($query));

        return $this->shows()
            ->filter(fn (TmdbShow $show) => $needle !== '' && Str::contains(Str::lower($show->name), $needle))
            ->values();
    }

    /**
     * @return Collection<int, TmdbShow>
     */
    private function shows(): Collection
    {
        return collect([
            new TmdbShow(2316, 'The Office', 2005, $this->poster('The Office', 'US', '#1d4ed8'), 'The everyday lives of office employees in the Scranton, Pennsylvania branch of a paper company.'),
            new TmdbShow(2996, 'The Office', 2001, $this->poster('The Office', 'UK', '#b91c1c'), 'The day-to-day lives of the staff at a paper merchant in Slough.'),
            new TmdbShow(95396, 'Severance', 2022, $this->poster('Severance', '', '#0f766e'), 'Employees agree to have their work and personal memories surgically divided.'),
            new TmdbShow(1399, 'Game of Thrones', 2011, $this->poster('Game of Thrones', '', '#78350f'), 'Noble families fight for control of the Iron Throne.'),
            new TmdbShow(999999901, 'Untitled Pilot', null, null, null),
        ]);
    }

    /**
     * A plain coloured poster drawn as an SVG data URI, so the fake needs no
     * network to show a poster.
     */
    private function poster(string $title, string $subtitle, string $colour): string
    {
        $title = e($title);
        $subtitle = e($subtitle);

        $svg = <<<SVG
            <svg xmlns="http://www.w3.org/2000/svg" width="185" height="278" viewBox="0 0 185 278">
              <rect width="185" height="278" fill="{$colour}"/>
              <text x="92.5" y="130" fill="#fff" font-family="sans-serif" font-size="20" font-weight="bold" text-anchor="middle">{$title}</text>
              <text x="92.5" y="160" fill="#fff" font-family="sans-serif" font-size="16" text-anchor="middle">{$subtitle}</text>
            </svg>
            SVG;

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }
}
