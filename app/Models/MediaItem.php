<?php

namespace App\Models;

use App\Enums\MediaType;
use Carbon\CarbonImmutable;
use Database\Factories\MediaItemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A show, season or episode (and later a movie, book or video). Seasons belong
 * to a show and episodes to a season through parent_id.
 *
 * @property int $id
 * @property MediaType $type
 * @property int|null $parent_id
 * @property string $title
 * @property int|null $number
 * @property CarbonImmutable|null $released_on
 * @property int|null $tmdb_id
 * @property string|null $imdb_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['type', 'parent_id', 'title', 'number', 'released_on', 'tmdb_id', 'imdb_id'])]
class MediaItem extends Model
{
    /** @use HasFactory<MediaItemFactory> */
    use HasFactory;

    protected static function booted(): void
    {
        // SQL Server can't cascade a self-referencing foreign key, so children
        // are deleted here, each through its own model so this recurses.
        static::deleting(function (MediaItem $item): void {
            $item->children()->get()->each->delete();
        });
    }

    /**
     * @return BelongsTo<MediaItem, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(MediaItem::class, 'parent_id');
    }

    /**
     * @return HasMany<MediaItem, $this>
     */
    public function children(): HasMany
    {
        return $this->hasMany(MediaItem::class, 'parent_id');
    }

    /**
     * Every episode of a show, found through its seasons.
     *
     * @return Builder<MediaItem>
     */
    public function episodes(): Builder
    {
        return MediaItem::query()
            ->where('type', MediaType::Episode)
            ->whereIn('parent_id', MediaItem::query()->select('id')->where('parent_id', $this->id));
    }

    /**
     * @return HasMany<MediaLog, $this>
     */
    public function logs(): HasMany
    {
        return $this->hasMany(MediaLog::class);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => MediaType::class,
            'parent_id' => 'integer',
            'number' => 'integer',
            'released_on' => 'immutable_date',
            'tmdb_id' => 'integer',
        ];
    }
}
