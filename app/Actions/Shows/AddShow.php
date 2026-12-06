<?php

namespace App\Actions\Shows;

use App\Enums\MediaStatus;
use App\Enums\MediaType;
use App\Models\MediaItem;
use App\Models\MediaLog;
use App\Models\User;
use App\Services\Tmdb\TmdbClient;
use App\Services\Tmdb\TmdbEpisode;
use App\Services\Tmdb\TmdbUnavailableException;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Adds a TV show from TMDB to a user's archive, with all of its seasons and
 * episodes.
 *
 * Shows, seasons and episodes are shared by everyone, so a show someone else
 * added is reused, and adding a show again brings in any new seasons and
 * episodes and refreshes the names and dates of the rest. Nothing is ever
 * removed, and the user's logs are left as they are. The show is in the user's
 * archive once they have a log for it.
 */
class AddShow
{
    /**
     * How many episodes to look up or insert in one query. SQL Server allows
     * 2,100 parameters in a query, and an inserted episode takes nine.
     */
    private const int CHUNK = 200;

    public function __construct(private readonly TmdbClient $tmdb) {}

    /**
     * @throws TmdbUnavailableException
     */
    public function __invoke(User $user, int $tmdbId): MediaItem
    {
        // Everything is fetched before anything is saved, so a failure part
        // way through leaves the archive as it was.
        $details = $this->tmdb->showDetails($tmdbId);

        return DB::transaction(function () use ($user, $details): MediaItem {
            $show = $this->save(MediaType::Show, $details->tmdbId, [
                'parent_id' => null,
                'title' => $details->name,
                'number' => null,
                'released_on' => $details->firstAirDate,
                'imdb_id' => $details->imdbId,
            ]);

            foreach ($details->seasons as $tmdbSeason) {
                $season = $this->save(MediaType::Season, $tmdbSeason->tmdbId, [
                    'parent_id' => $show->id,
                    'title' => $tmdbSeason->name,
                    'number' => $tmdbSeason->number,
                    'released_on' => $tmdbSeason->airDate,
                ]);

                $this->saveEpisodes($season, $tmdbSeason->episodes);
            }

            MediaLog::firstOrCreate(
                ['user_id' => $user->id, 'media_item_id' => $show->id],
                ['status' => MediaStatus::Planned],
            );

            return $show;
        });
    }

    /**
     * Save a season's episodes: changed ones are updated one by one, and new
     * ones are inserted together, so a long-running show needs few queries.
     *
     * @param  array<int, TmdbEpisode>  $tmdbEpisodes
     */
    private function saveEpisodes(MediaItem $season, array $tmdbEpisodes): void
    {
        $existing = collect($tmdbEpisodes)
            ->map(fn (TmdbEpisode $episode) => $episode->tmdbId)
            ->chunk(self::CHUNK)
            ->flatMap(fn (Collection $ids) => MediaItem::query()
                ->where('type', MediaType::Episode)
                ->whereIn('tmdb_id', $ids->values())
                ->get())
            ->keyBy('tmdb_id');

        $now = now();
        $new = [];

        foreach ($tmdbEpisodes as $tmdbEpisode) {
            $attributes = [
                'parent_id' => $season->id,
                'title' => $tmdbEpisode->name,
                'number' => $tmdbEpisode->number,
                'released_on' => $tmdbEpisode->airDate,
            ];

            $episode = $existing->get($tmdbEpisode->tmdbId);

            if ($episode !== null) {
                $episode->update($attributes);

                continue;
            }

            $new[$tmdbEpisode->tmdbId] = [
                'type' => MediaType::Episode->value,
                'tmdb_id' => $tmdbEpisode->tmdbId,
                'imdb_id' => null,
                ...$attributes,
                'released_on' => $tmdbEpisode->airDate?->toDateString(),
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        foreach (array_chunk(array_values($new), self::CHUNK) as $rows) {
            MediaItem::insert($rows);
        }
    }

    /**
     * @param  array{parent_id: int|null, title: string, number: int|null, released_on: CarbonImmutable|null, imdb_id?: string|null}  $attributes
     */
    private function save(MediaType $type, int $tmdbId, array $attributes): MediaItem
    {
        return MediaItem::updateOrCreate(['type' => $type, 'tmdb_id' => $tmdbId], $attributes);
    }
}
