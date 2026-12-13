<?php

namespace App\Actions\Shows;

use App\Enums\MediaStatus;
use App\Enums\MediaType;
use App\Models\MediaItem;
use App\Models\MediaLog;
use App\Models\User;
use App\Support\RoughDate;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Marks every episode of some seasons as watched at once, all at the same
 * time, for logging a season or show watched in the past.
 *
 * Episodes already watched keep the date they have, and episodes that haven't
 * come out yet, or have no release date, are left unwatched. An episode with
 * a log that isn't finished keeps its log, now finished, and its reaction.
 */
class MarkEpisodesWatched
{
    /**
     * How many logs to insert in one query. SQL Server allows 2,100
     * parameters in a query, and an inserted log takes seven.
     */
    private const int CHUNK = 250;

    /**
     * @param  Builder<MediaItem>  $seasons  The seasons, selecting only their IDs.
     * @return int How many episodes were marked as watched.
     */
    public function __invoke(User $user, Builder $seasons, RoughDate $when): int
    {
        $finished = [
            'status' => MediaStatus::Finished->value,
            'finished_on' => $when->date?->toDateString(),
            'finished_on_precision' => $when->precision->value,
        ];

        // Episodes are found through subqueries, so a long-running show
        // doesn't need thousands of IDs.
        $episodes = fn () => MediaItem::query()
            ->where('type', MediaType::Episode)
            ->whereIn('parent_id', $seasons)
            ->whereNotNull('released_on')
            ->where('released_on', '<=', RoughDate::latestToday()->toDateString());

        return DB::transaction(function () use ($user, $finished, $episodes): int {
            $now = now();

            $updated = MediaLog::query()
                ->where('user_id', $user->id)
                ->where('status', '!=', MediaStatus::Finished)
                ->whereIn('media_item_id', $episodes()->select('id'))
                ->update([...$finished, 'updated_at' => $now]);

            $unlogged = $episodes()
                ->whereDoesntHave('logs', fn (Builder $query) => $query->where('user_id', $user->id))
                ->orderBy('id')
                ->pluck('id');

            foreach ($unlogged->chunk(self::CHUNK) as $ids) {
                MediaLog::insert($ids->map(fn (int $id) => [
                    'user_id' => $user->id,
                    'media_item_id' => $id,
                    ...$finished,
                    'created_at' => $now,
                    'updated_at' => $now,
                ])->values()->all());
            }

            return $updated + $unlogged->count();
        });
    }
}
