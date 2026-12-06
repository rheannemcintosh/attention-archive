<?php

use App\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    config()->set('services.tmdb.fake', false);
    config()->set('services.tmdb.token', 'test-token');
    Http::preventStrayRequests();
});

/**
 * @param  list<array<string, mixed>>  $results
 */
function fakeTmdbSearch(array $results): void
{
    Http::fake([
        'api.themoviedb.org/3/search/tv*' => Http::response([
            'page' => 1,
            'results' => $results,
            'total_pages' => 1,
            'total_results' => count($results),
        ]),
    ]);
}

/**
 * @return array<string, mixed>
 */
function tmdbShow(int $id, string $name, string $firstAirDate = '', ?string $posterPath = null): array
{
    return [
        'id' => $id,
        'name' => $name,
        'original_name' => $name,
        'first_air_date' => $firstAirDate,
        'poster_path' => $posterPath,
        'overview' => "About {$name}.",
    ];
}

test('guests are redirected to the login page', function () {
    $this->get(route('shows.search', ['q' => 'Severance']))
        ->assertRedirect(route('login'));
});

test('the search page opens without searching', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('shows.search'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('shows/Search')
            ->where('query', '')
            ->where('results', null)
            ->where('unavailable', false));

    Http::assertNothingSent();
});

test('a blank search does not reach TMDB', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('shows.search', ['q' => '   ']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('results', null));

    Http::assertNothingSent();
});

test('searching lists the matching TV shows with their title, first-air year and poster', function () {
    fakeTmdbSearch([tmdbShow(95396, 'Severance', '2022-02-17', '/severance.jpg')]);

    $this->actingAs(User::factory()->create())
        ->get(route('shows.search', ['q' => 'Severance']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('shows/Search')
            ->where('query', 'Severance')
            ->where('unavailable', false)
            ->has('results', 1)
            ->where('results.0', [
                'tmdbId' => 95396,
                'addedShowId' => null,
                'name' => 'Severance',
                'firstAirYear' => 2022,
                'posterUrl' => 'https://image.tmdb.org/t/p/w185/severance.jpg',
                'overview' => 'About Severance.',
            ]));

    Http::assertSent(fn (Request $request) => $request->method() === 'GET'
        && str_starts_with($request->url(), 'https://api.themoviedb.org/3/search/tv?')
        && $request['query'] === 'Severance'
        && $request['include_adult'] === 'false'
        && $request->hasHeader('Authorization', 'Bearer test-token'));
});

test('shows that share a name are told apart by first-air year and poster', function () {
    fakeTmdbSearch([
        tmdbShow(2316, 'The Office', '2005-03-24', '/us.jpg'),
        tmdbShow(2996, 'The Office', '2001-07-09', '/uk.jpg'),
    ]);

    $this->actingAs(User::factory()->create())
        ->get(route('shows.search', ['q' => 'The Office']))
        ->assertInertia(fn (Assert $page) => $page
            ->has('results', 2)
            ->where('results.0.name', 'The Office')
            ->where('results.0.firstAirYear', 2005)
            ->where('results.0.posterUrl', 'https://image.tmdb.org/t/p/w185/us.jpg')
            ->where('results.1.name', 'The Office')
            ->where('results.1.firstAirYear', 2001)
            ->where('results.1.posterUrl', 'https://image.tmdb.org/t/p/w185/uk.jpg'));
});

test('a show with no known air date or poster is still listed', function () {
    fakeTmdbSearch([tmdbShow(1, 'Untitled Pilot')]);

    $this->actingAs(User::factory()->create())
        ->get(route('shows.search', ['q' => 'Untitled']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('results.0.firstAirYear', null)
            ->where('results.0.posterUrl', null));
});

test('a search with no matches returns no results', function () {
    fakeTmdbSearch([]);

    $this->actingAs(User::factory()->create())
        ->get(route('shows.search', ['q' => 'zzzzzzzz']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('results', [])
            ->where('unavailable', false));
});

test('when TMDB fails the user is asked to try again later', function (Closure $fake) {
    $fake();

    $this->actingAs(User::factory()->create())
        ->get(route('shows.search', ['q' => 'Severance']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('query', 'Severance')
            ->where('results', null)
            ->where('unavailable', true));
})->with([
    'server error' => fn () => Http::fake(['api.themoviedb.org/*' => Http::response(['status_message' => 'Oops'], 500)]),
    'rejected token' => fn () => Http::fake(['api.themoviedb.org/*' => Http::response(['status_message' => 'Invalid API key'], 401)]),
    'rate limited' => fn () => Http::fake(['api.themoviedb.org/*' => Http::response([], 429)]),
    'connection failure' => fn () => Http::fake(['api.themoviedb.org/*' => Http::failedConnection()]),
    'unreadable response' => fn () => Http::fake(['api.themoviedb.org/*' => Http::response('<html>', 200)]),
    'no token set' => fn () => config()->set('services.tmdb.token', null),
]);

test('a very long search is rejected', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('shows.search', ['q' => str_repeat('a', 201)]))
        ->assertSessionHasErrors('q');

    Http::assertNothingSent();
});
