<?php

use App\Enums\MediaType;
use App\Models\MediaItem;
use App\Models\MediaLog;
use Illuminate\Database\UniqueConstraintViolationException;

test('a show, its seasons and its episodes can be saved and traced back', function () {
    $show = MediaItem::factory()->create(['title' => 'Severance']);
    $season = MediaItem::factory()->season($show, 2)->create();
    $episode = MediaItem::factory()->episode($season, 3)->create(['title' => 'Who Is Alive?']);

    $episode = MediaItem::find($episode->id);

    expect($episode->type)->toBe(MediaType::Episode)
        ->and($episode->number)->toBe(3)
        ->and($episode->parent->type)->toBe(MediaType::Season)
        ->and($episode->parent->number)->toBe(2)
        ->and($episode->parent->parent->title)->toBe('Severance')
        ->and($episode->parent->parent->parent)->toBeNull()
        ->and($show->children()->pluck('id')->all())->toBe([$season->id])
        ->and($season->children()->pluck('id')->all())->toBe([$episode->id]);
});

test('the same TMDB item cannot be saved twice', function () {
    MediaItem::factory()->create(['type' => MediaType::Show, 'tmdb_id' => 95396]);

    MediaItem::factory()->create(['type' => MediaType::Show, 'tmdb_id' => 95396]);
})->throws(UniqueConstraintViolationException::class);

test('items of different types can share a TMDB ID', function () {
    $show = MediaItem::factory()->create(['tmdb_id' => 1000]);
    MediaItem::factory()->season($show)->create(['tmdb_id' => 1000]);

    expect(MediaItem::where('tmdb_id', 1000)->count())->toBe(2);
});

test('several items with no TMDB ID can be saved', function () {
    $show = MediaItem::factory()->create();
    MediaItem::factory()->season($show, 1)->create(['tmdb_id' => null]);
    MediaItem::factory()->season($show, 2)->create(['tmdb_id' => null]);
    MediaItem::factory()->count(2)->create(['tmdb_id' => null]);

    expect(MediaItem::whereNull('tmdb_id')->count())->toBe(4);
});

test('deleting a show deletes its seasons, episodes and their logs', function () {
    $show = MediaItem::factory()->create();
    $season = MediaItem::factory()->season($show)->create();
    $episode = MediaItem::factory()->episode($season)->create();
    MediaLog::factory()->create(['media_item_id' => $episode->id]);
    $otherShow = MediaItem::factory()->create();

    $show->delete();

    expect(MediaItem::pluck('id')->all())->toBe([$otherShow->id])
        ->and(MediaLog::count())->toBe(0);
});
