<?php

use App\Enums\MediaStatus;
use App\Enums\Reaction;
use App\Models\MediaItem;
use App\Models\MediaLog;
use App\Models\User;
use App\Support\RoughDate;
use Carbon\CarbonImmutable;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-06 12:00:00', 'UTC'));

    $this->user = User::factory()->create();
    $this->show = MediaItem::factory()->create(['title' => 'Severance']);
    $this->season = MediaItem::factory()->season($this->show, 1)->create();
    $this->episode = MediaItem::factory()->episode($this->season, 1)->create(['title' => 'Good News About Hell']);
    MediaLog::factory()->for($this->user)->create(['media_item_id' => $this->show->id]);
});

/**
 * @param  array<string, mixed>  $data
 */
function markWatched(array $data, ?MediaItem $episode = null, ?MediaItem $show = null): TestResponse
{
    $test = test();

    return $test->actingAs($test->user)
        ->from(route('shows.show', $show ?? $test->show))
        ->put(route('shows.episodes.watched.update', [$show ?? $test->show, $episode ?? $test->episode]), $data);
}

function episodeLog(): ?MediaLog
{
    return MediaLog::where('media_item_id', test()->episode->id)->first();
}

test('an episode can be marked as watched today', function () {
    markWatched(['precision' => 'day', 'date' => '2026-12-06'])
        ->assertRedirect(route('shows.show', $this->show))
        ->assertSessionHasNoErrors();

    expect(episodeLog())
        ->user_id->toBe($this->user->id)
        ->status->toBe(MediaStatus::Finished)
        ->and(episodeLog()->finished->equals(RoughDate::day(2026, 12, 6)))->toBeTrue();
});

test('an episode can be marked as watched on a date, in a month, in a year or at an unknown time', function (array $data, RoughDate $expected) {
    markWatched($data)->assertSessionHasNoErrors();

    expect(episodeLog()->finished->equals($expected))->toBeTrue();
})->with([
    'exact date' => [['precision' => 'day', 'date' => '2019-06-12'], RoughDate::day(2019, 6, 12)],
    'month' => [['precision' => 'month', 'date' => '2019-06'], RoughDate::month(2019, 6)],
    'year' => [['precision' => 'year', 'date' => '2015'], RoughDate::year(2015)],
    'unknown' => [['precision' => 'unknown'], RoughDate::unknown()],
    'unknown ignores a date' => [['precision' => 'unknown', 'date' => '2015'], RoughDate::unknown()],
]);

test('today in a time zone ahead of UTC is allowed', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-06 23:00:00', 'UTC'));

    markWatched(['precision' => 'day', 'date' => '2026-12-07'])->assertSessionHasNoErrors();
});

test('a date in the future or that is not a date is refused', function (array $data) {
    markWatched($data)->assertSessionHasErrors('date');

    expect(episodeLog())->toBeNull();
})->with([
    'tomorrow everywhere' => [['precision' => 'day', 'date' => '2026-12-08']],
    'next month' => [['precision' => 'month', 'date' => '2027-01']],
    'next year' => [['precision' => 'year', 'date' => '2027']],
    'no date' => [['precision' => 'day']],
    'month as a date' => [['precision' => 'day', 'date' => '2019-06']],
    'not a real day' => [['precision' => 'day', 'date' => '2019-02-30']],
    'day as a month' => [['precision' => 'month', 'date' => '2019-06-12']],
    'not a year' => [['precision' => 'year', 'date' => 'soon']],
    'too long ago' => [['precision' => 'year', 'date' => '1899']],
]);

test('the precision must be one of the options', function () {
    markWatched(['precision' => 'week', 'date' => '2019-06-12'])->assertSessionHasErrors('precision');

    expect(episodeLog())->toBeNull();
});

test('when an episode was watched can be changed to any other option, keeping its reaction', function () {
    markWatched(['precision' => 'year', 'date' => '2015']);
    episodeLog()->update(['reaction' => Reaction::Perfect]);

    markWatched(['precision' => 'day', 'date' => '2015-03-01'])->assertSessionHasNoErrors();

    expect(MediaLog::where('media_item_id', $this->episode->id)->count())->toBe(1)
        ->and(episodeLog()->finished->equals(RoughDate::day(2015, 3, 1)))->toBeTrue()
        ->and(episodeLog()->reaction)->toBe(Reaction::Perfect);

    markWatched(['precision' => 'unknown'])->assertSessionHasNoErrors();

    expect(episodeLog()->finished->equals(RoughDate::unknown()))->toBeTrue();
});

test('an episode can be unmarked, removing its reaction', function () {
    MediaLog::factory()->for($this->user)->create([
        'media_item_id' => $this->episode->id,
        'status' => MediaStatus::Finished,
        'finished' => RoughDate::year(2015),
        'reaction' => Reaction::Pleasant,
    ]);
    $otherUsersLog = MediaLog::factory()->create([
        'media_item_id' => $this->episode->id,
        'status' => MediaStatus::Finished,
    ]);

    $this->actingAs($this->user)
        ->from(route('shows.show', $this->show))
        ->delete(route('shows.episodes.watched.destroy', [$this->show, $this->episode]))
        ->assertRedirect(route('shows.show', $this->show));

    expect(MediaLog::where('media_item_id', $this->episode->id)->pluck('id')->all())->toBe([$otherUsersLog->id]);
});

test('the show page shows which episodes are watched and how many of each season', function () {
    $second = MediaItem::factory()->episode($this->season, 2)->create();
    $third = MediaItem::factory()->episode($this->season, 3)->create();
    MediaLog::factory()->for($this->user)->create([
        'media_item_id' => $this->episode->id,
        'status' => MediaStatus::Finished,
        'finished' => RoughDate::month(2019, 6),
        'reaction' => Reaction::Perfect,
    ]);
    MediaLog::factory()->for($this->user)->create([
        'media_item_id' => $second->id,
        'status' => MediaStatus::Finished,
        'finished' => RoughDate::unknown(),
    ]);
    // Another user's watch doesn't count.
    MediaLog::factory()->create(['media_item_id' => $third->id, 'status' => MediaStatus::Finished]);

    $this->actingAs($this->user)
        ->get(route('shows.show', $this->show))
        ->assertInertia(fn (Assert $page) => $page
            ->where('seasons.0.watchedCount', 2)
            ->where('seasons.0.episodes.0.watched', ['precision' => 'month', 'date' => '2019-06-01', 'hasReaction' => true])
            ->where('seasons.0.episodes.1.watched', ['precision' => 'unknown', 'date' => null, 'hasReaction' => false])
            ->where('seasons.0.episodes.2.watched', null)
        );
});

test('guests cannot mark episodes as watched', function () {
    $this->put(route('shows.episodes.watched.update', [$this->show, $this->episode]), ['precision' => 'unknown'])
        ->assertRedirect(route('login'));
    $this->delete(route('shows.episodes.watched.destroy', [$this->show, $this->episode]))
        ->assertRedirect(route('login'));
});

test('an episode can only be marked through its own show, in the user\'s archive', function () {
    $otherShow = MediaItem::factory()->create();
    MediaLog::factory()->for($this->user)->create(['media_item_id' => $otherShow->id]);

    markWatched(['precision' => 'unknown'], show: $otherShow)->assertNotFound();
    markWatched(['precision' => 'unknown'], episode: $this->season)->assertNotFound();

    $notInArchive = MediaItem::factory()->create();
    $season = MediaItem::factory()->season($notInArchive)->create();
    $episode = MediaItem::factory()->episode($season)->create();

    markWatched(['precision' => 'unknown'], $episode, $notInArchive)->assertNotFound();

    $this->actingAs($this->user)
        ->delete(route('shows.episodes.watched.destroy', [$otherShow, $this->episode]))
        ->assertNotFound();

    expect(MediaLog::whereIn('media_item_id', [$this->episode->id, $this->season->id, $episode->id])->count())->toBe(0);
});
