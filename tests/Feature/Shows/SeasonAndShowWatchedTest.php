<?php

use App\Enums\MediaStatus;
use App\Enums\Reaction;
use App\Models\MediaItem;
use App\Models\MediaLog;
use App\Models\User;
use App\Support\RoughDate;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-06 12:00:00', 'UTC'));

    $this->user = User::factory()->create();
    $this->show = MediaItem::factory()->create(['title' => 'Severance']);
    $this->seasonOne = MediaItem::factory()->season($this->show, 1)->create();
    $this->seasonTwo = MediaItem::factory()->season($this->show, 2)->create();
    $this->specials = MediaItem::factory()->season($this->show, 0)->create(['title' => 'Specials']);

    $released = ['released_on' => '2022-02-18'];
    $this->seasonOneEpisodes = collect([1, 2, 3])->map(fn (int $n) => MediaItem::factory()->episode($this->seasonOne, $n)->create($released));
    $this->seasonTwoEpisodes = collect([1, 2])->map(fn (int $n) => MediaItem::factory()->episode($this->seasonTwo, $n)->create($released));
    $this->special = MediaItem::factory()->episode($this->specials, 1)->create($released);

    MediaLog::factory()->for($this->user)->create(['media_item_id' => $this->show->id]);
});

/**
 * @param  array<string, mixed>  $data
 */
function markSeasonWatched(array $data, ?MediaItem $season = null, ?MediaItem $show = null): TestResponse
{
    $test = test();

    return $test->actingAs($test->user)
        ->from(route('shows.show', $show ?? $test->show))
        ->put(route('shows.seasons.watched.update', [$show ?? $test->show, $season ?? $test->seasonOne]), $data);
}

/**
 * @param  array<string, mixed>  $data
 */
function markShowWatched(array $data, ?MediaItem $show = null): TestResponse
{
    $test = test();

    return $test->actingAs($test->user)
        ->from(route('shows.show', $show ?? $test->show))
        ->put(route('shows.watched.update', $show ?? $test->show), $data);
}

/**
 * The user's logs for the given episodes, keyed by episode ID.
 *
 * @param  iterable<MediaItem>  $episodes
 * @return Collection<int, MediaLog>
 */
function logsFor(iterable $episodes): Collection
{
    return MediaLog::query()
        ->where('user_id', test()->user->id)
        ->whereIn('media_item_id', collect($episodes)->pluck('id'))
        ->get()
        ->keyBy('media_item_id');
}

test('every episode in a season can be marked as watched with any kind of date', function (array $data, RoughDate $expected) {
    markSeasonWatched($data)
        ->assertRedirect(route('shows.show', $this->show))
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Marked 3 episodes as watched.']);

    $logs = logsFor($this->seasonOneEpisodes);

    expect($logs)->toHaveCount(3);
    $logs->each(fn (MediaLog $log) => expect($log->status)->toBe(MediaStatus::Finished)
        ->and($log->finished->equals($expected))->toBeTrue());

    expect(logsFor([...$this->seasonTwoEpisodes, $this->special]))->toBeEmpty();
})->with([
    'today' => [['precision' => 'day', 'date' => '2026-12-06'], RoughDate::day(2026, 12, 6)],
    'exact date' => [['precision' => 'day', 'date' => '2022-03-01'], RoughDate::day(2022, 3, 1)],
    'month' => [['precision' => 'month', 'date' => '2022-03'], RoughDate::month(2022, 3)],
    'year' => [['precision' => 'year', 'date' => '2022'], RoughDate::year(2022)],
    'unknown' => [['precision' => 'unknown'], RoughDate::unknown()],
]);

test('every episode in every season of a show can be marked as watched, leaving out the specials', function () {
    markShowWatched(['precision' => 'year', 'date' => '2023'])
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Marked 5 episodes as watched.']);

    $logs = logsFor([...$this->seasonOneEpisodes, ...$this->seasonTwoEpisodes]);

    expect($logs)->toHaveCount(5);
    $logs->each(fn (MediaLog $log) => expect($log->finished->equals(RoughDate::year(2023)))->toBeTrue());

    expect(logsFor([$this->special]))->toBeEmpty();
});

test('the specials can be included when marking a show as watched', function () {
    markShowWatched(['precision' => 'unknown', 'include_specials' => true])
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Marked 6 episodes as watched.']);

    expect(logsFor([$this->special]))->toHaveCount(1);
});

test('the specials season can be marked as watched on its own', function () {
    markSeasonWatched(['precision' => 'unknown'], $this->specials)
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Marked 1 episode as watched.']);

    expect(logsFor([$this->special]))->toHaveCount(1);
});

test('episodes already watched keep their dates and reactions', function () {
    [$first, $second] = $this->seasonOneEpisodes;
    MediaLog::factory()->for($this->user)->create([
        'media_item_id' => $first->id,
        'status' => MediaStatus::Finished,
        'finished' => RoughDate::month(2022, 2),
        'reaction' => Reaction::Perfect,
    ]);

    markSeasonWatched(['precision' => 'year', 'date' => '2024'])
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Marked 2 episodes as watched.']);

    $logs = logsFor($this->seasonOneEpisodes);

    expect(MediaLog::where('media_item_id', $first->id)->count())->toBe(1)
        ->and($logs[$first->id]->finished->equals(RoughDate::month(2022, 2)))->toBeTrue()
        ->and($logs[$first->id]->reaction)->toBe(Reaction::Perfect)
        ->and($logs[$second->id]->finished->equals(RoughDate::year(2024)))->toBeTrue();
});

test('an episode with a log that is not finished is finished, keeping its log and reaction', function () {
    $episode = $this->seasonOneEpisodes[0];
    $log = MediaLog::factory()->for($this->user)->create([
        'media_item_id' => $episode->id,
        'status' => MediaStatus::Started,
        'started' => RoughDate::year(2022),
        'reaction' => Reaction::Pleasant,
    ]);

    markSeasonWatched(['precision' => 'year', 'date' => '2024'])
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Marked 3 episodes as watched.']);

    $log->refresh();

    expect(MediaLog::where('media_item_id', $episode->id)->count())->toBe(1)
        ->and($log->status)->toBe(MediaStatus::Finished)
        ->and($log->finished->equals(RoughDate::year(2024)))->toBeTrue()
        ->and($log->started->equals(RoughDate::year(2022)))->toBeTrue()
        ->and($log->reaction)->toBe(Reaction::Pleasant);
});

test('episodes that have not come out yet, or have no release date, stay unwatched', function () {
    $airsToday = MediaItem::factory()->episode($this->seasonTwo, 3)->create(['released_on' => '2026-12-06']);
    $tomorrow = MediaItem::factory()->episode($this->seasonTwo, 4)->create(['released_on' => '2026-12-08']);
    $undated = MediaItem::factory()->episode($this->seasonTwo, 5)->create(['released_on' => null]);

    markSeasonWatched(['precision' => 'unknown'], $this->seasonTwo)
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Marked 3 episodes as watched.']);

    expect(logsFor([$airsToday])->count())->toBe(1)
        ->and(logsFor([$tomorrow, $undated]))->toBeEmpty();
});

test('the user is told when there was nothing to mark', function () {
    markSeasonWatched(['precision' => 'unknown']);

    markSeasonWatched(['precision' => 'unknown'])
        ->assertInertiaFlash('toast', ['type' => 'info', 'message' => 'There were no unwatched episodes to mark.']);

    expect(logsFor($this->seasonOneEpisodes))->toHaveCount(3);
});

test('other users\' logs are not changed or counted', function () {
    $other = User::factory()->create();
    $othersLog = MediaLog::factory()->for($other)->create([
        'media_item_id' => $this->seasonOneEpisodes[0]->id,
        'status' => MediaStatus::Started,
    ]);

    markSeasonWatched(['precision' => 'unknown'])
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Marked 3 episodes as watched.']);

    expect($othersLog->refresh()->status)->toBe(MediaStatus::Started)
        ->and(logsFor($this->seasonOneEpisodes))->toHaveCount(3);
});

test('the date is validated as it is for one episode', function () {
    markSeasonWatched(['precision' => 'day', 'date' => '2026-12-08'])->assertSessionHasErrors('date');
    markShowWatched(['precision' => 'year', 'date' => '1899'])->assertSessionHasErrors('date');
    markShowWatched(['precision' => 'unknown', 'include_specials' => 'sometimes'])->assertSessionHasErrors('include_specials');

    expect(MediaLog::where('user_id', $this->user->id)->count())->toBe(1);
});

test('guests cannot mark seasons or shows as watched', function () {
    $this->put(route('shows.seasons.watched.update', [$this->show, $this->seasonOne]), ['precision' => 'unknown'])
        ->assertRedirect(route('login'));
    $this->put(route('shows.watched.update', $this->show), ['precision' => 'unknown'])
        ->assertRedirect(route('login'));
});

test('a season can only be marked through its own show, in the user\'s archive', function () {
    $otherShow = MediaItem::factory()->create();
    MediaLog::factory()->for($this->user)->create(['media_item_id' => $otherShow->id]);

    markSeasonWatched(['precision' => 'unknown'], show: $otherShow)->assertNotFound();
    markSeasonWatched(['precision' => 'unknown'], season: $this->seasonOneEpisodes[0])->assertNotFound();

    $notInArchive = MediaItem::factory()->create();
    $season = MediaItem::factory()->season($notInArchive)->create();
    MediaItem::factory()->episode($season)->create(['released_on' => '2022-02-18']);

    markSeasonWatched(['precision' => 'unknown'], $season, $notInArchive)->assertNotFound();
    markShowWatched(['precision' => 'unknown'], $notInArchive)->assertNotFound();
    markShowWatched(['precision' => 'unknown'], $this->seasonOne)->assertNotFound();

    expect(MediaLog::where('user_id', $this->user->id)->count())->toBe(2);
});
