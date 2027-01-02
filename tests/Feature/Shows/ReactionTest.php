<?php

use App\Enums\MediaStatus;
use App\Enums\Reaction;
use App\Models\MediaItem;
use App\Models\MediaLog;
use App\Models\User;
use App\Support\RoughDate;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->show = MediaItem::factory()->create(['title' => 'Severance']);
    $this->season = MediaItem::factory()->season($this->show, 1)->create();
    $this->episode = MediaItem::factory()->episode($this->season, 1)->create(['title' => 'Half Loop', 'released_on' => '2022-02-18']);
    $this->latest = MediaItem::factory()->episode($this->season, 2)->create(['title' => 'Hide and Seek', 'released_on' => '2022-02-25']);
    $this->showLog = MediaLog::factory()->for($this->user)->create(['media_item_id' => $this->show->id]);

    $this->actingAs($this->user)->from(route('shows.show', $this->show));
});

function react(MediaItem $item, string $reaction, ?MediaItem $show = null): TestResponse
{
    return test()->put(route('shows.reactions.update', [$show ?? test()->show, $item]), ['reaction' => $reaction]);
}

function reactionLog(MediaItem $item): ?MediaLog
{
    return MediaLog::query()->whereBelongsTo(test()->user)->whereBelongsTo($item)->first();
}

test('an episode, season or show can be given any reaction, which its page shows', function (string $level, string $prop, Reaction $reaction) {
    $item = ['show' => $this->show, 'season' => $this->season, 'episode' => $this->episode][$level];

    react($item, $reaction->value)
        ->assertRedirect(route('shows.show', $this->show))
        ->assertSessionHasNoErrors();

    $this->get(route('shows.show', $this->show))
        ->assertInertia(fn (Assert $page) => $page->where($prop, $reaction->value));
})->with([
    'show' => ['show', 'show.reaction'],
    'season' => ['season', 'seasons.0.reaction'],
    'episode' => ['episode', 'seasons.0.episodes.0.watched.reaction'],
])->with(Reaction::cases());

test('reacting to an unwatched episode marks it as watched with no date, and starts the show', function () {
    react($this->episode, 'pleasant')->assertInertiaFlashMissing('askFinished');

    expect(reactionLog($this->episode)->status)->toBe(MediaStatus::Finished)
        ->and(reactionLog($this->episode)->finished->equals(RoughDate::unknown()))->toBeTrue()
        ->and($this->showLog->refresh()->status)->toBe(MediaStatus::Started)
        ->and($this->showLog->started->equals(RoughDate::unknown()))->toBeTrue();
});

test('reacting to the latest episode asks whether the show is finished', function () {
    react($this->latest, 'perfect')->assertInertiaFlash('askFinished', ['precision' => 'unknown', 'date' => null]);
});

test('a different reaction replaces the old one, keeping when the episode was watched', function () {
    MediaLog::factory()->for($this->user)->create([
        'media_item_id' => $this->episode->id,
        'status' => MediaStatus::Finished,
        'finished' => RoughDate::year(2022),
        'reaction' => Reaction::Painful,
    ]);

    react($this->episode, 'praiseworthy')->assertSessionHasNoErrors();

    expect(MediaLog::query()->whereBelongsTo($this->episode)->count())->toBe(1)
        ->and(reactionLog($this->episode)->reaction)->toBe(Reaction::Praiseworthy)
        ->and(reactionLog($this->episode)->finished->equals(RoughDate::year(2022)))->toBeTrue();
});

test('clearing a reaction leaves the episode watched and the show with its status', function () {
    $othersLog = MediaLog::factory()->create(['media_item_id' => $this->episode->id, 'reaction' => Reaction::Perfect]);
    react($this->episode, 'perfect');
    react($this->season, 'perfect');
    react($this->show, 'perfect');

    foreach ([$this->episode, $this->season, $this->show] as $item) {
        $this->delete(route('shows.reactions.destroy', [$this->show, $item]))
            ->assertRedirect(route('shows.show', $this->show));

        expect(reactionLog($item)->reaction)->toBeNull();
    }

    expect(reactionLog($this->episode)->status)->toBe(MediaStatus::Finished)
        ->and($this->showLog->refresh()->status)->toBe(MediaStatus::Started)
        ->and($othersLog->refresh()->reaction)->toBe(Reaction::Perfect);
});

test('reacting to a season or show marks nothing as watched and leaves the show\'s status', function () {
    react($this->season, 'perfect');
    react($this->show, 'perfect');

    expect(reactionLog($this->episode))->toBeNull()
        ->and($this->showLog->refresh()->status)->toBe(MediaStatus::Planned);

    $this->get(route('shows.show', $this->show))->assertInertia(fn (Assert $page) => $page
        ->where('seasons.0.watchedCount', 0)
        ->where('seasons.0.episodes.0.watched', null));
});

test('a show keeps its reaction when its status changes', function () {
    react($this->show, 'painful');
    $this->put(route('shows.status.update', $this->show), ['status' => 'dropped', 'precision' => 'unknown']);
    $this->delete(route('shows.status.destroy', $this->show));

    expect($this->showLog->refresh()->reaction)->toBe(Reaction::Painful);
});

test('reactions can be listed in order, and filtered by reaction', function () {
    $specials = MediaItem::factory()->season($this->show, 0)->create(['title' => 'Specials']);
    $special = MediaItem::factory()->episode($specials, 1)->create(['title' => 'Inside Severance']);
    $andor = MediaItem::factory()->create(['title' => 'andor']);
    MediaLog::factory()->for($this->user)->create(['media_item_id' => $andor->id]);

    react($special, 'perfect');
    react($this->latest, 'perfect');
    react($this->episode, 'painful');
    react($this->season, 'perfect');
    react($this->show, 'pleasant');
    react($andor, 'perfect', $andor);
    // Another user's reaction isn't listed.
    MediaLog::factory()->create(['reaction' => Reaction::Perfect]);

    $titles = fn (array $query) => collect($this->get(route('reactions.index', $query))->assertOk()->inertiaProps('items'))->pluck('title')->all();

    expect($titles([]))->toBe(['andor', 'Severance', 'Season 1', 'Half Loop', 'Hide and Seek', 'Inside Severance'])
        ->and($titles(['reaction' => 'perfect']))->toBe(['andor', 'Season 1', 'Hide and Seek', 'Inside Severance'])
        ->and($titles(['reaction' => 'painful']))->toBe(['Half Loop'])
        ->and($titles(['reaction' => 'passable']))->toBe([])
        ->and($titles(['reaction' => 'nonsense']))->toHaveCount(6);

    $this->get(route('reactions.index', ['reaction' => 'painful']))->assertInertia(fn (Assert $page) => $page
        ->component('Reactions')
        ->where('reaction', 'painful')
        ->where('items.0', [
            'id' => $this->episode->id,
            'type' => 'episode',
            'title' => 'Half Loop',
            'showId' => $this->show->id,
            'showTitle' => 'Severance',
            'seasonNumber' => 1,
            'seasonTitle' => 'Season 1',
            'episodeNumber' => 1,
            'reaction' => 'painful',
        ]));
});

test('the reaction must be one of the five', function () {
    react($this->episode, 'ten')->assertSessionHasErrors('reaction');

    expect(reactionLog($this->episode))->toBeNull();
});

test('only the user\'s own archived shows, and their own seasons and episodes, can be reacted to', function () {
    $otherShow = MediaItem::factory()->create();
    react($otherShow, 'perfect', $otherShow)->assertNotFound();

    MediaLog::factory()->for($this->user)->create(['media_item_id' => $otherShow->id]);
    react($this->show, 'perfect', $otherShow)->assertNotFound();
    react($this->season, 'perfect', $otherShow)->assertNotFound();
    react($this->episode, 'perfect', $otherShow)->assertNotFound();

    expect(MediaLog::whereNotNull('reaction')->count())->toBe(0);
});

test('guests cannot see or give reactions', function () {
    auth()->logout();

    $this->get(route('reactions.index'))->assertRedirect(route('login'));
    react($this->show, 'perfect')->assertRedirect(route('login'));
});
