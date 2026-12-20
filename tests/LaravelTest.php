<?php

declare(strict_types=1);

namespace Filmstills\Tests;

use Filmstills\Exceptions\FilmstillsException;
use Filmstills\Filmstills;
use Filmstills\Laravel\FilmstillsServiceProvider;
use Illuminate\Support\ServiceProvider;
use Mockery\MockInterface;
use Orchestra\Testbench\TestCase;
use Symfony\Component\VarDumper\Cloner\VarCloner;
use Symfony\Component\VarDumper\Dumper\CliDumper;

class LaravelTest extends TestCase
{
    /** @return list<class-string<ServiceProvider>> */
    protected function getPackageProviders($app): array
    {
        $composer = json_decode((string) file_get_contents(__DIR__.'/../composer.json'), true);

        return $composer['extra']['laravel']['providers']; // the same list Laravel finds by itself
    }

    public function test_the_client_comes_from_the_container_with_the_configured_key(): void
    {
        config(['filmstills.key' => 'fs_config']);
        $client = app(Filmstills::class);

        $this->assertSame($client, app(Filmstills::class));
        $this->assertSame('fs_config', (fn () => $this->apiKey->getValue())->call($client));
        $this->assertSame([30, 2, 60], [config('filmstills.timeout'), config('filmstills.max_retries'), config('filmstills.max_retry_wait')]);
    }

    public function test_a_missing_key_is_explained(): void
    {
        config(['filmstills.key' => null]);
        $this->expectException(FilmstillsException::class);
        $this->expectExceptionMessage('FILMSTILLS_API_KEY');
        app(Filmstills::class);
    }

    public function test_dump_does_not_show_the_key(): void
    {
        config(['filmstills.key' => 'fs_config']);
        $dump = (new CliDumper)->dump((new VarCloner)->cloneVar(app(Filmstills::class)), true);

        $this->assertStringContainsString('apiKey', (string) $dump);
        $this->assertStringNotContainsString('fs_config', (string) $dump);
    }

    public function test_the_config_can_be_published(): void
    {
        $this->assertSame([config_path('filmstills.php')], array_values(ServiceProvider::pathsToPublish(FilmstillsServiceProvider::class, 'filmstills-config')));
    }

    public function test_the_client_can_be_mocked(): void
    {
        $this->mock(Filmstills::class, fn (MockInterface $mock) => $mock->shouldReceive('folders')->andReturn([]));
        $this->assertSame([], app(Filmstills::class)->folders());
    }
}
