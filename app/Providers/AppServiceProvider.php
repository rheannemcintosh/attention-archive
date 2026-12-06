<?php

namespace App\Providers;

use App\Services\Tmdb\FakeTmdbClient;
use App\Services\Tmdb\TmdbClient;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(TmdbClient::class, fn (): TmdbClient => config('services.tmdb.fake') && ! $this->app->isProduction()
            ? new FakeTmdbClient
            : new TmdbClient(
                token: config('services.tmdb.token'),
                baseUrl: config('services.tmdb.base_url'),
                imageBaseUrl: config('services.tmdb.image_base_url'),
            ));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
