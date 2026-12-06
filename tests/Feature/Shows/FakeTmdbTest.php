<?php

use App\Models\User;
use App\Services\Tmdb\FakeTmdbClient;
use App\Services\Tmdb\TmdbClient;
use App\Services\Tmdb\TmdbUnavailableException;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Http::preventStrayRequests();
});

/**
 * Bind the TMDB client again from the current config and environment.
 */
function freshTmdbClient(): TmdbClient
{
    app()->forgetInstance(TmdbClient::class);

    return app(TmdbClient::class);
}

test('TMDB_FAKE swaps in the fake client', function () {
    config()->set('services.tmdb.fake', true);

    expect(freshTmdbClient())->toBeInstanceOf(FakeTmdbClient::class);
});

test('the real client is used when TMDB_FAKE is off', function () {
    config()->set('services.tmdb.fake', false);

    expect(freshTmdbClient())->not->toBeInstanceOf(FakeTmdbClient::class);
});

test('the fake client is never used in production', function () {
    config()->set('services.tmdb.fake', true);
    app()->detectEnvironment(fn () => 'production');

    expect(freshTmdbClient())->not->toBeInstanceOf(FakeTmdbClient::class);
});

test('searching with the fake lists its shows without reaching TMDB', function () {
    config()->set('services.tmdb.fake', true);
    freshTmdbClient();

    $this->actingAs(User::factory()->create())
        ->get(route('shows.search', ['q' => 'the office']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('results', 2)
            ->where('results.0.firstAirYear', 2005)
            ->where('results.1.firstAirYear', 2001)
            ->where('results.0.posterUrl', fn (string $url) => str_starts_with($url, 'data:image/svg+xml;base64,')));

    Http::assertNothingSent();
});

test('the fake covers no matches, a show with no year or poster, and being offline', function () {
    $fake = new FakeTmdbClient;

    expect($fake->searchShows('zzzz'))->toBeEmpty()
        ->and($fake->searchShows('pilot')->first())
        ->firstAirYear->toBeNull()
        ->posterUrl->toBeNull();

    $fake->searchShows(FakeTmdbClient::OFFLINE_QUERY);
})->throws(TmdbUnavailableException::class);
