<?php

namespace App\Actions\Shows;

use App\Enums\MediaStatus;
use App\Models\MediaItem;
use App\Models\MediaLog;
use App\Models\User;
use App\Support\RoughDate;
use Closure;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

/**
 * Keeps a show's status in step with its episodes while some of them are
 * marked as watched.
 *
 * Watching the first episode of a show that hasn't been started starts it,
 * with the episode's date. Watching the latest episode of a show that hasn't
 * been finished only asks whether it has been, as more may still come out.
 */
class TrackShowProgress
{
    /**
     * @template T
     *
     * @param  Closure(): T  $mark  Marks the episodes as watched.
     * @return T
     */
    public function __invoke(User $user, MediaItem $show, RoughDate $when, Closure $mark): mixed
    {
        return DB::transaction(function () use ($user, $show, $when, $mark): mixed {
            $log = MediaLog::query()->whereBelongsTo($user)->whereBelongsTo($show)->firstOrFail();
            $latest = $this->latestEpisode($show);

            $hadWatchedAny = $this->hasWatchedAny($user, $show);
            $hadWatchedLatest = $this->hasWatched($user, $latest);

            $result = $mark();

            if ($log->status === MediaStatus::Planned && ! $hadWatchedAny && $this->hasWatchedAny($user, $show)) {
                $log->update(['status' => MediaStatus::Started, 'started' => $when]);
            }

            if ($log->status !== MediaStatus::Finished && ! $hadWatchedLatest && $this->hasWatched($user, $latest)) {
                Inertia::flash('askFinished', $when->toArray());
            }

            return $result;
        });
    }

    /**
     * The last episode that has come out, leaving out the specials, which are
     * season 0 on TMDB.
     */
    private function latestEpisode(MediaItem $show): ?MediaItem
    {
        return MediaItem::query()
            ->select('media_items.*')
            ->join('media_items as seasons', 'seasons.id', '=', 'media_items.parent_id')
            ->where('seasons.parent_id', $show->id)
            ->where('seasons.number', '!=', 0)
            ->where('media_items.released_on', '<=', RoughDate::latestToday()->toDateString())
            ->orderByDesc('seasons.number')
            ->orderByDesc('media_items.number')
            ->first();
    }

    private function hasWatched(User $user, ?MediaItem $episode): bool
    {
        return $episode !== null && MediaLog::query()
            ->whereBelongsTo($user)
            ->whereBelongsTo($episode)
            ->where('status', MediaStatus::Finished)
            ->exists();
    }

    private function hasWatchedAny(User $user, MediaItem $show): bool
    {
        return MediaLog::query()
            ->whereBelongsTo($user)
            ->where('status', MediaStatus::Finished)
            ->whereIn('media_item_id', $show->episodes()->select('id'))
            ->exists();
    }
}
