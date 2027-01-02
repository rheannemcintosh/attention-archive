<?php

use App\Enums\MediaStatus;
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
    $this->specials = MediaItem::factory()->season($this->show, 0)->create();
    $this->first = MediaItem::factory()->episode($this->season, 1)->create(['released_on' => '2022-02-18']);
    $this->latest = MediaItem::factory()->episode($this->season, 2)->create(['released_on' => '2022-02-25']);
    $this->upcoming = MediaItem::factory()->episode($this->season, 3)->create(['released_on' => '2027-02-25']);
    $this->special = MediaItem::factory()->episode($this->specials, 1)->create(['released_on' => '2023-01-01']);
    $this->log = MediaLog::factory()->for($this->user)->create(['media_item_id' => $this->show->id]);

    $this->actingAs($this->user)->from(route('shows.show', $this->show));
});

/**
 * @param  array<string, mixed>  $data
 */
function setStatus(string $status, array $data = ['precision' => 'unknown']): TestResponse
{
    return test()->put(route('shows.status.update', test()->show), ['status' => $status, ...$data]);
}

/**
 * @param  array<string, mixed>  $data
 */
function watchEpisode(MediaItem $episode, array $data = ['precision' => 'year', 'date' => '2022']): TestResponse
{
    return test()->put(route('shows.episodes.watched.update', [test()->show, $episode]), $data)->assertSessionHasNoErrors();
}

test('a show can be marked as started with any kind of date', function (array $data, RoughDate $expected) {
    setStatus('started', $data)
        ->assertRedirect(route('shows.show', $this->show))
        ->assertSessionHasNoErrors();

    $log = $this->log->refresh();

    expect($log->status)->toBe(MediaStatus::Started)
        ->and($log->started->equals($expected))->toBeTrue()
        ->and($log->finished)->toBeNull();

    $this->get(route('shows.show', $this->show))->assertInertia(fn (Assert $page) => $page
        ->where('show.status', ['value' => 'started', 'started' => $expected->toArray(), 'finished' => null]));
})->with([
    'exact date' => [['precision' => 'day', 'date' => '2022-03-01'], RoughDate::day(2022, 3, 1)],
    'month' => [['precision' => 'month', 'date' => '2022-03'], RoughDate::month(2022, 3)],
    'year' => [['precision' => 'year', 'date' => '2022'], RoughDate::year(2022)],
    'unknown' => [['precision' => 'unknown'], RoughDate::unknown()],
]);

test('a started show can be marked as finished or dropped, keeping its start date', function (string $status) {
    setStatus('started', ['precision' => 'year', 'date' => '2022']);
    setStatus($status, ['precision' => 'month', 'date' => '2023-05'])->assertSessionHasNoErrors();

    $log = $this->log->refresh();

    expect($log->status->value)->toBe($status)
        ->and($log->started->equals(RoughDate::year(2022)))->toBeTrue()
        ->and($log->finished->equals(RoughDate::month(2023, 5)))->toBeTrue();
})->with(['finished', 'dropped']);

test('a show that was never started can be finished or dropped, and given a start date later', function (string $status) {
    setStatus($status, ['precision' => 'year', 'date' => '2022'])->assertSessionHasNoErrors();

    expect($this->log->refresh()->status->value)->toBe($status)
        ->and($this->log->started)->toBeNull();

    $this->put(route('shows.started.update', $this->show), ['precision' => 'year', 'date' => '2021'])->assertSessionHasNoErrors();

    expect($this->log->refresh()->status->value)->toBe($status)
        ->and($this->log->started->equals(RoughDate::year(2021)))->toBeTrue();
})->with(['finished', 'dropped']);

test('a show cannot be finished or dropped before it was started', function (string $status) {
    setStatus('started', ['precision' => 'month', 'date' => '2022-03']);

    setStatus($status, ['precision' => 'day', 'date' => '2022-02-28'])->assertSessionHasErrors('date');
    expect($this->log->refresh()->status)->toBe(MediaStatus::Started);

    setStatus($status, ['precision' => 'year', 'date' => '2022'])->assertSessionHasNoErrors();

    $this->put(route('shows.started.update', $this->show), ['precision' => 'year', 'date' => '2023'])->assertSessionHasErrors('date');
    expect($this->log->refresh()->started->equals(RoughDate::month(2022, 3)))->toBeTrue();
})->with(['finished', 'dropped']);

test('the status and date are validated', function () {
    setStatus('planned')->assertSessionHasErrors('status');
    setStatus('paused')->assertSessionHasErrors('status');
    setStatus('started', ['precision' => 'day', 'date' => '2026-12-08'])->assertSessionHasErrors('date');
    setStatus('started', ['precision' => 'day'])->assertSessionHasErrors(['date' => 'Choose a date.']);

    expect($this->log->refresh()->status)->toBe(MediaStatus::Planned);
});

test('a start date cannot be given to a show with no status', function () {
    $this->put(route('shows.started.update', $this->show), ['precision' => 'unknown'])->assertNotFound();
});

test('watching a show again removes its finish date', function () {
    setStatus('finished', ['precision' => 'year', 'date' => '2022']);
    setStatus('started', ['precision' => 'year', 'date' => '2024'])->assertSessionHasNoErrors();

    expect($this->log->refresh()->status)->toBe(MediaStatus::Started)
        ->and($this->log->finished)->toBeNull();
});

test('changing or clearing the status leaves watched episodes as they are', function () {
    watchEpisode($this->first);
    setStatus('dropped');

    $this->delete(route('shows.status.destroy', $this->show))->assertRedirect(route('shows.show', $this->show));

    $log = $this->log->refresh();
    $episodeLog = MediaLog::where('media_item_id', $this->first->id)->sole();

    expect($log->status)->toBe(MediaStatus::Planned)
        ->and($log->started)->toBeNull()
        ->and($log->finished)->toBeNull()
        ->and($episodeLog->status)->toBe(MediaStatus::Finished)
        ->and($episodeLog->finished->equals(RoughDate::year(2022)))->toBeTrue();
});

test('watching the first episode starts the show with its date, and later ones leave it', function () {
    watchEpisode($this->first, ['precision' => 'month', 'date' => '2022-03']);

    expect($this->log->refresh()->status)->toBe(MediaStatus::Started)
        ->and($this->log->started->equals(RoughDate::month(2022, 3)))->toBeTrue();

    watchEpisode($this->latest, ['precision' => 'year', 'date' => '2020']);

    expect($this->log->refresh()->started->equals(RoughDate::month(2022, 3)))->toBeTrue();
});

test('watching an episode leaves a status the user chose or cleared', function () {
    setStatus('dropped');
    watchEpisode($this->first);
    expect($this->log->refresh()->status)->toBe(MediaStatus::Dropped);

    $this->delete(route('shows.status.destroy', $this->show));
    watchEpisode($this->special);
    expect($this->log->refresh()->status)->toBe(MediaStatus::Planned);
});

test('marking a whole season or show starts the show and asks whether it is finished', function (string $route) {
    $this->put(route($route, $route === 'shows.watched.update' ? $this->show : [$this->show, $this->season]), ['precision' => 'year', 'date' => '2022'])
        ->assertInertiaFlash('askFinished', ['precision' => 'year', 'date' => '2022-01-01']);

    expect($this->log->refresh()->status)->toBe(MediaStatus::Started)
        ->and($this->log->started->equals(RoughDate::year(2022)))->toBeTrue();
})->with(['shows.watched.update', 'shows.seasons.watched.update']);

test('marking a season with nothing to mark does not start the show', function () {
    $empty = MediaItem::factory()->season($this->show, 2)->create();

    $this->put(route('shows.seasons.watched.update', [$this->show, $empty]), ['precision' => 'unknown']);

    expect($this->log->refresh()->status)->toBe(MediaStatus::Planned);
});

test('watching the latest episode that is out asks whether the show is finished', function () {
    watchEpisode($this->first)->assertInertiaFlashMissing('askFinished');
    watchEpisode($this->special)->assertInertiaFlashMissing('askFinished');
    watchEpisode($this->latest)->assertInertiaFlash('askFinished', ['precision' => 'year', 'date' => '2022-01-01']);

    expect($this->log->refresh()->status)->toBe(MediaStatus::Started);
});

test('the question is not asked when only changing a date, or when the show is finished', function () {
    watchEpisode($this->latest);
    // Flash data lasts until a page is shown, as it is after the redirect.
    $this->get(route('shows.show', $this->show));

    watchEpisode($this->latest, ['precision' => 'unknown'])->assertInertiaFlashMissing('askFinished');

    $this->delete(route('shows.episodes.watched.destroy', [$this->show, $this->latest]));
    setStatus('finished');
    watchEpisode($this->latest)->assertInertiaFlashMissing('askFinished');
});

test('my shows lists the shows in the archive by name, and can be filtered by status', function () {
    $statuses = ['Andor' => 'started', 'dark' => 'finished', 'Lost' => 'dropped'];
    foreach ($statuses as $title => $status) {
        MediaLog::factory()->for($this->user)->create([
            'media_item_id' => MediaItem::factory()->create(['title' => $title])->id,
            'status' => $status,
        ]);
    }
    // Neither watched episodes nor other users' shows are listed.
    MediaLog::factory()->for($this->user)->create(['media_item_id' => $this->first->id, 'status' => 'finished']);
    MediaLog::factory()->create(['status' => 'finished']);

    $titles = fn (array $query) => collect($this->get(route('shows.index', $query))->assertOk()->inertiaProps('shows'))->pluck('title')->all();

    expect($titles([]))->toBe(['Andor', 'dark', 'Lost', 'Severance'])
        ->and($titles(['status' => 'started']))->toBe(['Andor'])
        ->and($titles(['status' => 'finished']))->toBe(['dark'])
        ->and($titles(['status' => 'dropped']))->toBe(['Lost'])
        ->and($titles(['status' => 'nonsense']))->toHaveCount(4);
});

test('only the user\'s own archived shows can be given a status', function () {
    $notInArchive = MediaItem::factory()->create();
    $othersLog = MediaLog::factory()->create(['media_item_id' => $this->show->id]);

    setStatus('finished');
    $this->put(route('shows.status.update', $notInArchive), ['status' => 'started', 'precision' => 'unknown'])->assertNotFound();
    $this->delete(route('shows.status.destroy', $notInArchive))->assertNotFound();

    expect($othersLog->refresh()->status)->toBe(MediaStatus::Planned);
});

test('guests cannot see or change statuses', function () {
    auth()->logout();

    $this->get(route('shows.index'))->assertRedirect(route('login'));
    setStatus('started')->assertRedirect(route('login'));
});
