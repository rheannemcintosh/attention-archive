<?php

use App\Enums\MediaStatus;
use App\Enums\MediaType;
use App\Models\MediaItem;
use App\Models\MediaLog;
use App\Models\User;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    config()->set('services.tmdb.fake', false);
    config()->set('services.tmdb.token', 'test-token');
    Http::preventStrayRequests();
});

/**
 * @param  list<array{number: int, episodes: list<array{number: int, name: string, air_date?: string|null}>}>  $seasons
 * @return array<string, mixed>
 */
function tmdbSeries(int $id, string $name, array $seasons, ?string $imdbId = 'tt0000001', string $firstAirDate = '2022-02-17'): array
{
    return [
        'id' => $id,
        'name' => $name,
        'first_air_date' => $firstAirDate,
        'external_ids' => ['imdb_id' => $imdbId],
        'seasons' => array_map(fn (array $season) => [
            'id' => $id * 100 + $season['number'],
            'season_number' => $season['number'],
            'name' => $season['number'] === 0 ? 'Specials' : "Season {$season['number']}",
            'air_date' => null,
        ], $seasons),
    ];
}

/**
 * Fake TMDB's show page, answering every append_to_response with the seasons
 * it asks for. The first fake for a URL wins, so a test that changes a show
 * starts again from no fakes with forgetHttpFakes().
 *
 * @param  list<array{number: int, episodes: list<array{number: int, name: string, air_date?: string|null}>}>  $seasons
 */
function fakeTmdbSeries(int $id, string $name, array $seasons, ?string $imdbId = 'tt0000001'): void
{
    Http::fake([
        "api.themoviedb.org/3/tv/{$id}?*" => function (Request $request) use ($id, $name, $seasons, $imdbId) {
            $response = tmdbSeries($id, $name, $seasons, $imdbId);

            foreach (explode(',', (string) ($request['append_to_response'] ?? '')) as $appended) {
                if (preg_match('#^season/(\d+)$#', $appended, $matches) !== 1) {
                    continue;
                }

                $season = collect($seasons)->firstWhere('number', (int) $matches[1]);

                // Like the real TMDB, a season fetched this way has a string
                // _id and no numeric id.
                $response[$appended] = [
                    '_id' => dechex($id * 100 + $season['number']),
                    'season_number' => $season['number'],
                    'name' => $season['number'] === 0 ? 'Specials' : "Season {$season['number']}",
                    'episodes' => array_map(fn (array $episode) => [
                        'id' => ($id * 100 + $season['number']) * 1000 + $episode['number'],
                        'episode_number' => $episode['number'],
                        'name' => $episode['name'],
                        'air_date' => $episode['air_date'] ?? null,
                        'overview' => 'Kept out of the archive.',
                    ], $season['episodes']),
                ];
            }

            return Http::response($response);
        },
    ]);
}

function forgetHttpFakes(): void
{
    Http::swap(new HttpFactory(app('events')));
    Http::preventStrayRequests();
}

/**
 * @return list<array{number: int, episodes: list<array{number: int, name: string, air_date?: string|null}>}>
 */
function severanceSeasons(): array
{
    return [
        ['number' => 0, 'episodes' => [['number' => 1, 'name' => 'Inside Severance']]],
        ['number' => 1, 'episodes' => [
            ['number' => 1, 'name' => 'Good News About Hell', 'air_date' => '2022-02-18'],
            ['number' => 2, 'name' => 'Half Loop', 'air_date' => '2022-02-18'],
        ]],
        ['number' => 2, 'episodes' => [['number' => 1, 'name' => 'Hello, Ms. Cobel', 'air_date' => '2025-01-17']]],
    ];
}

function addShow(User $user, int $tmdbId): TestResponse
{
    return test()->actingAs($user)->post(route('shows.store'), ['tmdb_id' => $tmdbId]);
}

test('guests cannot add a show', function () {
    $this->post(route('shows.store'), ['tmdb_id' => 95396])->assertRedirect(route('login'));

    expect(MediaItem::count())->toBe(0);
});

test('adding a show brings in its seasons and episodes and opens its page', function () {
    fakeTmdbSeries(95396, 'Severance', severanceSeasons());
    $user = User::factory()->create();

    $response = addShow($user, 95396);

    $show = MediaItem::where('type', MediaType::Show)->sole();

    $response->assertRedirect(route('shows.show', $show));

    expect($show->title)->toBe('Severance')
        ->and($show->tmdb_id)->toBe(95396)
        ->and($show->imdb_id)->toBe('tt0000001')
        ->and($show->released_on->toDateString())->toBe('2022-02-17')
        ->and($show->children()->count())->toBe(3)
        ->and(MediaItem::where('type', MediaType::Episode)->count())->toBe(4);

    $episode = MediaItem::where('title', 'Half Loop')->sole();

    expect($episode->type)->toBe(MediaType::Episode)
        ->and($episode->number)->toBe(2)
        ->and($episode->released_on->toDateString())->toBe('2022-02-18')
        ->and($episode->parent->number)->toBe(1)
        ->and($episode->parent->tmdb_id)->toBe(9539601)
        ->and($episode->parent->parent_id)->toBe($show->id);

    expect(MediaLog::sole())
        ->user_id->toEqual($user->id)
        ->media_item_id->toEqual($show->id)
        ->status->toBe(MediaStatus::Planned);

    Http::assertSent(fn (Request $request) => str_starts_with($request->url(), 'https://api.themoviedb.org/3/tv/95396?')
        && $request['append_to_response'] === 'season/0,season/1,season/2'
        && $request->hasHeader('Authorization', 'Bearer test-token'));
});

test('a show with many seasons is fetched twenty seasons at a time', function () {
    $seasons = array_map(fn (int $number) => ['number' => $number, 'episodes' => [['number' => 1, 'name' => "S{$number}E1"]]], range(1, 45));
    fakeTmdbSeries(1, 'Long Runner', $seasons);

    addShow(User::factory()->create(), 1)->assertRedirect();

    expect(MediaItem::where('type', MediaType::Season)->count())->toBe(45)
        ->and(MediaItem::where('type', MediaType::Episode)->count())->toBe(45);

    // One request for the show itself, then three for its seasons.
    Http::assertSentCount(4);
});

test('the show page lists seasons in order with specials last, and episodes in order', function () {
    fakeTmdbSeries(95396, 'Severance', severanceSeasons());
    $user = User::factory()->create();
    addShow($user, 95396);
    $show = MediaItem::where('type', MediaType::Show)->sole();

    $this->actingAs($user)
        ->get(route('shows.show', $show))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('shows/Show')
            ->where('show.id', $show->id)
            ->where('show.title', 'Severance')
            ->where('show.firstAirYear', 2022)
            ->where('show.imdbUrl', 'https://www.imdb.com/title/tt0000001/')
            ->has('seasons', 3)
            ->where('seasons.0.title', 'Season 1')
            ->where('seasons.1.title', 'Season 2')
            ->where('seasons.2.title', 'Specials')
            ->has('seasons.0.episodes', 2)
            ->where('seasons.0.episodes.0', fn ($episode) => $episode['number'] === 1
                && $episode['title'] === 'Good News About Hell'
                && $episode['releasedOn'] === '2022-02-18')
            ->where('seasons.0.episodes.1.number', 2)
            ->where('seasons.0.episodes.1.title', 'Half Loop')
            ->where('seasons.2.episodes.0.releasedOn', null));
});

test('the IMDb link is left out when the show has no IMDb ID', function () {
    fakeTmdbSeries(1, 'Untitled Pilot', [], imdbId: null);
    $user = User::factory()->create();
    addShow($user, 1);

    $this->actingAs($user)
        ->get(route('shows.show', MediaItem::sole()))
        ->assertInertia(fn (Assert $page) => $page
            ->where('show.imdbUrl', null)
            ->where('seasons', []));
});

test('an episode\'s description is fetched from TMDB when it is opened', function () {
    fakeTmdbSeries(95396, 'Severance', severanceSeasons());
    $user = User::factory()->create();
    addShow($user, 95396);
    $show = MediaItem::where('type', MediaType::Show)->sole();
    $episode = MediaItem::where('title', 'Half Loop')->sole();

    Http::fake([
        'api.themoviedb.org/3/tv/95396/season/1/episode/2*' => Http::response(['overview' => 'Mark takes Helly on a tour.']),
    ]);

    $this->actingAs($user)
        ->getJson(route('shows.episodes.show', [$show, $episode]))
        ->assertOk()
        ->assertExactJson(['overview' => 'Mark takes Helly on a tour.', 'unavailable' => false]);
});

test('an episode with no description says so, and a TMDB failure is reported', function () {
    fakeTmdbSeries(95396, 'Severance', severanceSeasons());
    $user = User::factory()->create();
    addShow($user, 95396);
    $show = MediaItem::where('type', MediaType::Show)->sole();
    $first = MediaItem::where('title', 'Good News About Hell')->sole();
    $second = MediaItem::where('title', 'Half Loop')->sole();

    Http::fake([
        'api.themoviedb.org/3/tv/95396/season/1/episode/1*' => Http::response(['overview' => '']),
        'api.themoviedb.org/3/tv/95396/season/1/episode/2*' => Http::response([], 500),
    ]);

    $this->actingAs($user)
        ->getJson(route('shows.episodes.show', [$show, $first]))
        ->assertExactJson(['overview' => null, 'unavailable' => false]);

    $this->actingAs($user)
        ->getJson(route('shows.episodes.show', [$show, $second]))
        ->assertExactJson(['overview' => null, 'unavailable' => true]);
});

test('an episode can only be opened through its own show', function () {
    $user = User::factory()->create();
    $show = MediaItem::factory()->create();
    MediaLog::factory()->for($user)->create(['media_item_id' => $show->id]);
    $otherShow = MediaItem::factory()->create();
    $episode = MediaItem::factory()->episode(MediaItem::factory()->season($otherShow)->create())->create();

    $this->actingAs($user)
        ->getJson(route('shows.episodes.show', [$show, $episode]))
        ->assertNotFound();
});

test('a show that is not in the user\'s archive cannot be opened', function () {
    $show = MediaItem::factory()->create();
    MediaLog::factory()->create(['media_item_id' => $show->id]);
    $season = MediaItem::factory()->season($show)->create();
    $user = User::factory()->create();

    $this->actingAs($user)->get(route('shows.show', $show))->assertNotFound();

    MediaLog::factory()->for($user)->create(['media_item_id' => $season->id]);
    $this->actingAs($user)->get(route('shows.show', $season))->assertNotFound();
});

test('adding a show again does not add it twice, adds new episodes and leaves what was watched', function () {
    fakeTmdbSeries(95396, 'Severance', severanceSeasons());
    $user = User::factory()->create();
    addShow($user, 95396);

    $watched = MediaItem::where('title', 'Good News About Hell')->sole();
    $log = MediaLog::factory()->for($user)->create([
        'media_item_id' => $watched->id,
        'status' => MediaStatus::Finished,
    ]);
    $showLog = MediaLog::where('media_item_id', MediaItem::where('type', MediaType::Show)->sole()->id)->sole();
    $showLog->update(['status' => MediaStatus::Started]);

    $seasons = severanceSeasons();
    $seasons[2]['episodes'][] = ['number' => 2, 'name' => 'Goodbye, Mrs. Selvig', 'air_date' => '2025-01-24'];
    $seasons[] = ['number' => 3, 'episodes' => [['number' => 1, 'name' => 'Season 3 Opener']]];
    forgetHttpFakes();
    fakeTmdbSeries(95396, 'Severance', $seasons);

    addShow($user, 95396)->assertRedirect(route('shows.show', $showLog->media_item_id));

    expect(MediaItem::where('type', MediaType::Show)->count())->toBe(1)
        ->and(MediaItem::where('type', MediaType::Season)->count())->toBe(4)
        ->and(MediaItem::where('type', MediaType::Episode)->count())->toBe(6)
        ->and(MediaItem::where('title', 'Goodbye, Mrs. Selvig')->exists())->toBeTrue()
        ->and(MediaItem::find($watched->id))->not->toBeNull()
        ->and(MediaLog::count())->toBe(2)
        ->and($log->fresh()->status)->toBe(MediaStatus::Finished)
        ->and($showLog->fresh()->status)->toBe(MediaStatus::Started);
});

test('a show someone else added is reused, and added to this user\'s archive', function () {
    fakeTmdbSeries(95396, 'Severance', severanceSeasons());
    addShow(User::factory()->create(), 95396);
    $user = User::factory()->create();

    addShow($user, 95396);

    $show = MediaItem::where('type', MediaType::Show)->sole();

    expect(MediaItem::count())->toBe(8)
        ->and(MediaLog::where('user_id', $user->id)->sole()->media_item_id)->toEqual($show->id);
});

test('when TMDB fails nothing is added and the user is told', function () {
    Http::fake(['api.themoviedb.org/*' => Http::response([], 500)]);

    addShow(User::factory()->create(), 95396)
        ->assertRedirect()
        ->assertInertiaFlash('toast.type', 'error');

    expect(MediaItem::count())->toBe(0)
        ->and(MediaLog::count())->toBe(0);
});

test('a TMDB ID must be given', function (mixed $tmdbId) {
    $this->actingAs(User::factory()->create())
        ->post(route('shows.store'), ['tmdb_id' => $tmdbId])
        ->assertSessionHasErrors('tmdb_id');

    Http::assertNothingSent();
})->with([null, 'abc', 0]);

test('search results mark shows already in the archive and link to them', function () {
    $user = User::factory()->create();
    $mine = MediaItem::factory()->create(['tmdb_id' => 2316]);
    MediaLog::factory()->for($user)->create(['media_item_id' => $mine->id]);
    // In someone else's archive, but not this user's.
    $theirs = MediaItem::factory()->create(['tmdb_id' => 2996]);
    MediaLog::factory()->create(['media_item_id' => $theirs->id]);

    fakeTmdbSearch([tmdbShow(2316, 'The Office'), tmdbShow(2996, 'The Office')]);

    $this->actingAs($user)
        ->get(route('shows.search', ['q' => 'The Office']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('results.0.addedShowId', $mine->id)
            ->where('results.1.addedShowId', null));
});

test('searching adds nothing to the archive', function () {
    fakeTmdbSearch([tmdbShow(95396, 'Severance')]);

    $this->actingAs(User::factory()->create())
        ->get(route('shows.search', ['q' => 'Severance']))
        ->assertOk();

    expect(MediaItem::count())->toBe(0)
        ->and(MediaLog::count())->toBe(0);
});
