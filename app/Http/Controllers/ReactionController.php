<?php

namespace App\Http\Controllers;

use App\Actions\Shows\TrackShowProgress;
use App\Enums\MediaStatus;
use App\Enums\MediaType;
use App\Enums\Reaction;
use App\Http\Controllers\Concerns\FindsArchivedShows;
use App\Models\MediaItem;
use App\Models\MediaLog;
use App\Support\RoughDate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The user's reactions to episodes, seasons and shows. Each is chosen on its
 * own: a season's or show's reaction is never worked out from its episodes,
 * and doesn't mark any of them as watched.
 */
class ReactionController extends Controller
{
    use FindsArchivedShows;

    /**
     * List everything the user has reacted to, or only what they've given one
     * reaction. Each show is followed by its seasons, and each season by its
     * episodes.
     */
    public function index(Request $request): Response
    {
        $reaction = $request->enum('reaction', Reaction::class);

        $items = MediaLog::query()
            ->whereBelongsTo($request->user())
            ->whereNotNull('reaction')
            ->when($reaction, fn ($query) => $query->where('reaction', $reaction))
            ->with('mediaItem.parent.parent')
            ->get()
            ->map(function (MediaLog $log): array {
                $item = $log->mediaItem;

                [$show, $season, $episode] = match ($item->type) {
                    MediaType::Show => [$item, null, null],
                    MediaType::Season => [$item->parent, $item, null],
                    MediaType::Episode => [$item->parent?->parent, $item->parent, $item],
                };

                return [
                    'id' => $item->id,
                    'type' => $item->type->value,
                    'title' => $item->title,
                    'showId' => $show?->id,
                    'showTitle' => $show?->title,
                    'seasonNumber' => $season?->number,
                    'seasonTitle' => $season?->title,
                    'episodeNumber' => $episode?->number,
                    'reaction' => $log->reaction?->value,
                ];
            })
            ->sort(fn (array $a, array $b) => strnatcasecmp((string) $a['showTitle'], (string) $b['showTitle'])
                ?: $this->order($a) <=> $this->order($b))
            ->values()
            ->all();

        return Inertia::render('Reactions', [
            'items' => $items,
            'reaction' => $reaction?->value,
        ]);
    }

    /**
     * Give a show, or one of its seasons or episodes, a reaction in place of
     * any it had. An unwatched episode is also marked as watched, with no date.
     */
    public function update(Request $request, MediaItem $show, MediaItem $item, TrackShowProgress $track): RedirectResponse
    {
        $this->ensurePartOf($request, $show, $item);

        $validated = $request->validate([
            'reaction' => ['required', Rule::enum(Reaction::class)],
        ]);

        $user = $request->user();
        $log = MediaLog::query()->firstOrNew(
            ['user_id' => $user->id, 'media_item_id' => $item->id],
            ['status' => MediaStatus::Planned],
        );
        $log->reaction = Reaction::from($validated['reaction']);

        if ($item->type !== MediaType::Episode || $log->status === MediaStatus::Finished) {
            $log->save();

            return back();
        }

        $when = RoughDate::unknown();

        $track($user, $show, $when, fn () => $log->fill(['status' => MediaStatus::Finished, 'finished' => $when])->save());

        return back();
    }

    /**
     * Clear the reaction, leaving an episode marked as watched and a show's
     * status as it is.
     */
    public function destroy(Request $request, MediaItem $show, MediaItem $item): RedirectResponse
    {
        $this->ensurePartOf($request, $show, $item);

        MediaLog::query()
            ->whereBelongsTo($request->user())
            ->whereBelongsTo($item)
            ->update(['reaction' => null]);

        return back();
    }

    /**
     * The item must be the show itself, or a season or episode of it.
     */
    private function ensurePartOf(Request $request, MediaItem $show, MediaItem $item): void
    {
        match ($item->type) {
            MediaType::Show => abort_unless($item->is($show), 404),
            MediaType::Season => $this->ensureSeasonOf($request, $show, $item),
            MediaType::Episode => $this->ensureEpisodeOf($request, $show, $item),
        };

        $this->ensureInArchive($request, $show);
    }

    /**
     * Where an item comes within the list: shows with the same name apart, a
     * show before its seasons with the specials last, and a season before its
     * episodes.
     *
     * @param  array{id: int, showId: int|null, seasonTitle: string|null, seasonNumber: int|null, episodeNumber: int|null, type: string, ...}  $item
     * @return list<int>
     */
    private function order(array $item): array
    {
        return [
            (int) $item['showId'],
            $item['type'] === MediaType::Show->value ? 0 : 1,
            $item['seasonNumber'] === 0 ? 1 : 0,
            (int) $item['seasonNumber'],
            $item['type'] === MediaType::Episode->value ? 1 : 0,
            (int) $item['episodeNumber'],
            $item['id'],
        ];
    }
}
