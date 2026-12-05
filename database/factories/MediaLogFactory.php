<?php

namespace Database\Factories;

use App\Enums\MediaStatus;
use App\Models\MediaItem;
use App\Models\MediaLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MediaLog>
 */
class MediaLogFactory extends Factory
{
    /**
     * Define the model's default state: a planned item with no dates.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'media_item_id' => MediaItem::factory(),
            'status' => MediaStatus::Planned,
            'started' => null,
            'finished' => null,
            'reaction' => null,
        ];
    }
}
