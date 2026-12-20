<?php

declare(strict_types=1);

namespace Filmstills\Laravel;

use Filmstills\Filmstills;
use Illuminate\Contracts\Support\DeferrableProvider;
use Illuminate\Support\ServiceProvider;

/** Puts the client into the container: ask for Filmstills\Filmstills in a constructor or with app(). */
class FilmstillsServiceProvider extends ServiceProvider implements DeferrableProvider
{
    private const CONFIG = __DIR__.'/../../config/filmstills.php';

    public function register(): void
    {
        $this->mergeConfigFrom(self::CONFIG, 'filmstills');

        $this->app->singleton(Filmstills::class, fn () => new Filmstills(
            apiKey: config('filmstills.key'),
            timeout: config('filmstills.timeout'),
            maxRetries: config('filmstills.max_retries'),
            maxRetryWait: config('filmstills.max_retry_wait'),
        ));
    }

    public function boot(): void
    {
        $this->publishes([self::CONFIG => config_path('filmstills.php')], 'filmstills-config');
    }

    /** @return list<string> */
    public function provides(): array
    {
        return [Filmstills::class];
    }
}
