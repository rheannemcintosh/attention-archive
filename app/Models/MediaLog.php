<?php

namespace App\Models;

use App\Casts\AsRoughDate;
use App\Enums\MediaStatus;
use App\Enums\Reaction;
use App\Support\RoughDate;
use Database\Factories\MediaLogFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A user's history with one media item: where they are with it, when they
 * started and finished it, and what they thought of it.
 *
 * @property int $id
 * @property int $user_id
 * @property int $media_item_id
 * @property MediaStatus $status
 * @property RoughDate|null $started
 * @property RoughDate|null $finished
 * @property Reaction|null $reaction
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['user_id', 'media_item_id', 'status', 'started', 'finished', 'reaction'])]
class MediaLog extends Model
{
    /** @use HasFactory<MediaLogFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<MediaItem, $this>
     */
    public function mediaItem(): BelongsTo
    {
        return $this->belongsTo(MediaItem::class);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'media_item_id' => 'integer',
            'status' => MediaStatus::class,
            'started' => AsRoughDate::class,
            'finished' => AsRoughDate::class,
            'reaction' => Reaction::class,
        ];
    }
}
