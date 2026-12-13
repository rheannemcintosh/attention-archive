<?php

namespace App\Http\Controllers\Concerns;

use App\Enums\MediaType;
use App\Models\MediaItem;
use Illuminate\Http\Request;

trait FindsArchivedShows
{
    /**
     * Only shows the user has added can be opened, and only shows at all.
     */
    private function ensureInArchive(Request $request, MediaItem $show): void
    {
        abort_unless(
            $show->type === MediaType::Show && $show->logs()->where('user_id', $request->user()->id)->exists(),
            404,
        );
    }

    /**
     * A season can only be reached through its own show, which must be in
     * the user's archive.
     */
    private function ensureSeasonOf(Request $request, MediaItem $show, MediaItem $season): void
    {
        $this->ensureInArchive($request, $show);

        abort_unless(
            $season->type === MediaType::Season && $season->parent_id === $show->id,
            404,
        );
    }

    /**
     * An episode can only be reached through its own show, which must be in
     * the user's archive. Returns the episode's season.
     */
    private function ensureEpisodeOf(Request $request, MediaItem $show, MediaItem $episode): MediaItem
    {
        $this->ensureInArchive($request, $show);

        $season = $episode->parent;

        abort_unless(
            $episode->type === MediaType::Episode && $season?->parent_id === $show->id,
            404,
        );

        return $season;
    }
}
