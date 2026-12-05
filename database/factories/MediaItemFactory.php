<?php

namespace Database\Factories;

use App\Enums\MediaType;
use App\Models\MediaItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MediaItem>
 */
class MediaItemFactory extends Factory
{
    /**
     * Define the model's default state: a show.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'type' => MediaType::Show,
            'parent_id' => null,
            'title' => fake()->words(3, true),
            'number' => null,
            'released_on' => fake()->date(),
            'tmdb_id' => fake()->unique()->numberBetween(1, 10_000_000),
            'imdb_id' => 'tt'.fake()->unique()->numerify('#######'),
        ];
    }

    /**
     * A numbered season of the given show.
     */
    public function season(MediaItem $show, int $number = 1): static
    {
        return $this->state([
            'type' => MediaType::Season,
            'parent_id' => $show->id,
            'title' => "Season {$number}",
            'number' => $number,
            'imdb_id' => null,
        ]);
    }

    /**
     * A numbered episode of the given season.
     */
    public function episode(MediaItem $season, int $number = 1): static
    {
        return $this->state([
            'type' => MediaType::Episode,
            'parent_id' => $season->id,
            'number' => $number,
        ]);
    }
}
