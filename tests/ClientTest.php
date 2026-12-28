<?php

declare(strict_types=1);

namespace Filmstills\Tests;

use Closure;
use Filmstills\Exceptions\ApiConnectionException;
use Filmstills\Exceptions\ApiException;
use Filmstills\Exceptions\AuthenticationException;
use Filmstills\Exceptions\ClipException;
use Filmstills\Exceptions\FilmstillsException;
use Filmstills\Exceptions\InvalidRequestException;
use Filmstills\Exceptions\NotFoundException;
use Filmstills\Exceptions\PermissionDeniedException;
use Filmstills\Exceptions\QuotaExceededException;
use Filmstills\Exceptions\RateLimitException;
use Filmstills\Exceptions\ServerException;
use Filmstills\Filmstills;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use GuzzleHttp\Psr7\Utils;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;
use ReflectionMethod;
use SplFileInfo;
use Throwable;

class ClientTest extends TestCase
{
    private const SHOT = '1RNJ47E65GH2BH8VGS9ZM5H3BV';

    /** @var list<RequestInterface> */
    private array $sent = [];

    /** @var list<float> */
    private array $slept = [];

    /** @return array<string, Closure(Filmstills): mixed> operationId => a call with every option there is */
    private static function calls(): array
    {
        $filters = [
            'shot' => 'wide', 'light' => 'low_key', 'color' => ['teal', 'orange'], 'faces' => '1', 'aspect' => '2.39',
            'kind' => 'film', 'decade' => '1980', 'film' => 'alien-1979', 'limit' => 5,
        ];

        return [
            'search' => fn (Filmstills $c) => $c->search('neon rain', ...$filters, cursor: 'c', actor: 'sigourney-weaver'),
            'searchByImage' => fn (Filmstills $c) => $c->searchByImage(null, 'https://example.com/a.jpg', ...$filters),
            'lines' => fn (Filmstills $c) => $c->lines('you are special', film: 'alien-1979', limit: 5, cursor: 'c'),
            'similar' => fn (Filmstills $c) => $c->similar(self::SHOT, ...$filters),
            'frame' => fn (Filmstills $c) => $c->frame(self::SHOT, faces: true, names: true),
            'image' => fn (Filmstills $c) => $c->image(self::SHOT, width: 1280),
            'orderClip' => fn (Filmstills $c) => $c->orderClip(self::SHOT, format: 'gif', time: 1.5, end: 3),
            'clip' => fn (Filmstills $c) => $c->clip('clp_1'),
            'films' => fn (Filmstills $c) => $c->films(letter: '#', decade: 1980, kind: 'film', sort: 'year', limit: 5, cursor: 'c'),
            'film' => fn (Filmstills $c) => $c->film('alien-1979'),
            'filmFrames' => fn (Filmstills $c) => $c->filmFrames('alien-1979', limit: 5, cursor: 'c', actor: 'sigourney-weaver'),
            'saved' => fn (Filmstills $c) => $c->saved(folder: 12, limit: 5, cursor: 'c'),
            'save' => fn (Filmstills $c) => $c->save(self::SHOT, folders: [12]),
            'unsave' => fn (Filmstills $c) => $c->unsave(self::SHOT),
            'folders' => fn (Filmstills $c) => $c->folders(),
            'createFolder' => fn (Filmstills $c) => $c->createFolder('Neon'),
            'renameFolder' => fn (Filmstills $c) => $c->renameFolder(12, 'Neon'),
            'deleteFolder' => fn (Filmstills $c) => $c->deleteFolder(12),
            'addToFolder' => fn (Filmstills $c) => $c->addToFolder(12, self::SHOT),
            'removeFromFolder' => fn (Filmstills $c) => $c->removeFromFolder(12, self::SHOT),
            'limits' => fn (Filmstills $c) => $c->limits(),
        ];
    }

    /** @return array<string, array{method: string, path: string, operation: array<string, mixed>}> */
    private static function operations(): array
    {
        $spec = json_decode((string) file_get_contents(__DIR__.'/../openapi.json'), true);
        $operations = [];
        foreach ($spec['paths'] as $path => $methods) {
            unset($methods['parameters']);
            foreach ($methods as $method => $operation) {
                $operations[$operation['operationId']] = ['method' => strtoupper($method), 'path' => $path, 'operation' => $operation];
            }
        }

        return $operations;
    }

    /** @return iterable<string, array{string}> */
    public static function operationIds(): iterable
    {
        foreach (array_keys(self::operations()) as $id) {
            yield $id => [$id];
        }
    }

    /** Plays the API: gives the prepared answers in turn and keeps the requests. */
    private function client(Response|Throwable ...$answers): Filmstills
    {
        $this->sent = $this->slept = [];
        $stack = HandlerStack::create(new MockHandler(array_values($answers ?: [self::json(['data' => [], 'clip' => ['id' => 'clp_1']])])));
        $stack->push($this->recorder());
        $http = new Client(['handler' => $stack]);

        return new class('fs_test', function (float $seconds) {
            $this->slept[] = $seconds;
        }, $http) extends Filmstills
        {

            public function __construct(string $key, private Closure $onSleep, Client $http)
            {
                parent::__construct($key, http: $http);
            }

            protected function sleep(float $seconds): void
            {
                ($this->onSleep)($seconds);
            }
        };
    }

    private function recorder(): callable
    {
        return Middleware::tap(function (RequestInterface $request) {
            $this->sent[] = $request;
        });
    }

    /** @param  array<string, mixed>  $body */
    private static function json(array $body, int $status = 200): Response
    {
        return new Response($status, [], (string) json_encode($body));
    }

    private static function refusal(int $status, string $code, ?int $retryAfter = null): Response
    {
        $headers = $retryAfter === null ? [] : ['Retry-After' => (string) $retryAfter];

        return new Response($status, $headers, (string) json_encode(['error' => ['code' => $code, 'message' => 'Sorry.', 'details' => ['field' => 'q']]]));
    }

    private static function broken(): ConnectException
    {
        return new ConnectException('Connection refused', new Request('GET', '/'));
    }

    private function request(int $n = 0): RequestInterface
    {
        return $this->sent[$n];
    }

    /** @return array<string, string> */
    private function query(int $n = 0): array
    {
        parse_str($this->request($n)->getUri()->getQuery(), $query);

        return array_map(fn ($value) => is_string($value) ? $value : '', array_combine(array_map(strval(...), array_keys($query)), $query));
    }

    public function test_every_operation_of_the_api_has_a_method(): void
    {
        $this->assertEqualsCanonicalizing(array_keys(self::operations()), array_keys(self::calls()));
    }

    #[DataProvider('operationIds')]
    public function test_a_method_matches_the_api_description(string $id): void
    {
        ['method' => $method, 'path' => $path, 'operation' => $operation] = self::operations()[$id];
        self::calls()[$id]($this->client());
        $request = $this->request();

        $this->assertSame($method, $request->getMethod());
        $this->assertMatchesRegularExpression('#^/api/v1'.preg_replace('/{\w+}/', '[^/]+', $path).'$#', $request->getUri()->getPath());
        $this->assertSame('Bearer fs_test', $request->getHeaderLine('Authorization'));
        $this->assertSame('filmstills-php/'.Filmstills::VERSION, $request->getHeaderLine('User-Agent'));

        // Every parameter the API has is sent, and nothing else: a new one in openapi.json fails here.
        $query = array_filter($operation['parameters'] ?? [], fn ($p) => $p['in'] === 'query');
        $this->assertEqualsCanonicalizing(array_column($query, 'name'), array_keys($this->query()));
        $body = $operation['requestBody']['content']['application/json']['schema']['properties'] ?? [];
        $this->assertEqualsCanonicalizing(array_keys($body), array_keys((array) json_decode((string) $request->getBody(), true)));

        // The values named in the docs of the method are the ones the API takes.
        $docs = (string) (new ReflectionMethod(Filmstills::class, $id))->getDocComment();
        $enums = array_filter([...array_column(array_column($query, 'schema', 'name'), 'enum'), ...array_column($body, 'enum')]);
        foreach ($enums as $values) {
            $union = implode('|', array_map(fn ($value) => is_int($value) ? $value : "'{$value}'", $values));
            $this->assertStringContainsString("@param  {$union}|null", $docs);
        }
    }

    public function test_the_version_is_the_one_in_the_changelog(): void
    {
        preg_match('/^## (\S+)/m', (string) file_get_contents(__DIR__.'/../CHANGELOG.md'), $latest);
        $this->assertSame(Filmstills::VERSION, $latest[1] ?? null);
    }

    /** @return array<string, array{string}> */
    public static function keysWithSpaceAround(): array
    {
        return ['line break' => ["fs_secret\n"], 'Windows line break' => ["fs_secret\r\n"], 'spaces' => [" \tfs_secret "]];
    }

    #[DataProvider('keysWithSpaceAround')]
    public function test_space_around_the_api_key_is_removed(string $key): void
    {
        self::withKeyBothWays($key, function (?string $apiKey) {
            $stack = HandlerStack::create(new MockHandler([self::json(['data' => []])]));
            $stack->push($this->recorder());
            (new Filmstills($apiKey, http: new Client(['handler' => $stack])))->folders();
            $this->assertSame('Bearer fs_secret', $this->request()->getHeaderLine('Authorization'));
        });
    }

    /** @return array<string, array{string}> */
    public static function keysThatCannotBeSent(): array
    {
        return [
            'line break' => ["fs_se\ncret"], 'Windows line break' => ["fs_se\r\ncret"], 'escape' => ["fs_se\x1bcret"],
            'delete' => ["fs_se\x7fcret"], 'Cyrillic letter' => ["fs_se\u{441}ret"], 'zero width space' => ["fs_se\u{200b}cret"],
        ];
    }

    #[DataProvider('keysThatCannotBeSent')]
    public function test_an_api_key_that_cannot_be_sent_is_not_shown(string $key): void
    {
        self::withKeyBothWays($key, function (?string $apiKey) {
            try {
                new Filmstills($apiKey);
            } catch (FilmstillsException $e) {
                $this->assertStringContainsString('characters', $e->getMessage());
                $this->assertDoesNotMatchRegularExpression('/fs_|cret/', $e->getMessage());
                $this->assertNull($e->getPrevious());

                return;
            }
            $this->fail('the key was taken');
        });
    }

    public function test_an_api_key_of_spaces_is_no_key(): void
    {
        self::withKeyBothWays(" \n", function (?string $apiKey) {
            try {
                new Filmstills($apiKey);
            } catch (FilmstillsException $e) {
                $this->assertStringContainsString('No API key', $e->getMessage());

                return;
            }
            $this->fail('the key was taken');
        });
    }

    /**
     * Runs with the key given as the argument, then in the environment.
     *
     * @param  Closure(?string): void  $run
     */
    private static function withKeyBothWays(string $key, Closure $run): void
    {
        $before = $_SERVER['FILMSTILLS_API_KEY'] ?? null;
        unset($_SERVER['FILMSTILLS_API_KEY']);
        try {
            $run($key);
            $_SERVER['FILMSTILLS_API_KEY'] = $key;
            $run(null);
        } finally {
            unset($_SERVER['FILMSTILLS_API_KEY']);
            if ($before !== null) {
                $_SERVER['FILMSTILLS_API_KEY'] = $before;
            }
        }
    }

    public function test_two_colors_go_as_one_value(): void
    {
        $this->client()->search('neon', color: ['teal', 'orange']);
        $this->assertSame('teal,orange', $this->query()['color']);
    }

    public function test_answers_are_unwrapped(): void
    {
        $answer = self::json(['clip' => ['id' => 'clp_1'], 'data' => [['id' => 12]]]);
        $client = $this->client($answer, $answer, $answer);
        $this->assertSame(['id' => 'clp_1'], $client->clip('clp_1'));
        $this->assertSame(['id' => 'clp_1'], $client->orderClip(self::SHOT));
        $this->assertSame([['id' => 12]], $client->folders());
    }

    public function test_limits(): void
    {
        $answer = self::operations()['limits']['operation']['responses']['200']['content']['application/json']['example'];
        $limits = $this->client(self::json($answer))->limits();
        $this->assertSame($answer, $limits);
        // PHPStan checks here that the type knows the fields.
        $this->assertNull($limits['limits']['searches']['limit'], 'no limit is not the same as 0');
        $this->assertSame(0, $limits['limits']['image_and_dialogue_searches']['remaining']);
        $this->assertSame(1920, $limits['limits']['downloads']['max_width']);
    }

    public function test_a_line_without_a_clean_shot(): void
    {
        $frame = [
            'id' => 'N0SH0T00000000120000012345', 'placeholder' => true, 'time' => 123.45, 'timecode' => '00:02:03',
            'episode' => null, 'width' => 480, 'height' => 200, 'aspect' => 2.4, 'shot' => 'unknown', 'light' => 'unknown',
            'colors' => null, 'faces' => 0, 'has_preview' => false, 'url' => 'https://filmstills.io/films/alien-1979',
            'thumbnail_url' => 'https://filmstills.io/no-shot/123.5/125.0', 'preview_url' => null,
            'shot_seconds' => null, 'clip_seconds' => null, 'film' => null,
        ];
        $real = ['id' => self::SHOT, 'shot' => 'wide', 'light' => 'normal'] + $frame;
        unset($real['placeholder']);
        $line = ['text' => 'In space', 'time' => 123.45, 'end' => 125, 'timecode' => '00:02:03', 'episode' => null, 'film' => null];
        $answer = ['data' => [$line + ['frame' => $frame], $line + ['frame' => $real]], 'next_cursor' => null];

        $lines = $this->client(self::json($answer))->lines('in space');
        $this->assertSame($answer, $lines);
        // PHPStan checks here that the type of a shot knows placeholder.
        $shots = array_filter($lines['data'], fn (array $found) => ! ($found['frame']['placeholder'] ?? false));
        $this->assertSame([self::SHOT], array_column(array_column($shots, 'frame'), 'id'));
    }

    public function test_an_image_file_is_uploaded(): void
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'fs');
        file_put_contents($path, 'JPEG!');

        foreach ([$path, new SplFileInfo($path), Utils::streamFor('JPEG!')] as $image) {
            // The repeat sends the same file again.
            $this->client(self::refusal(503, 'busy', 1), self::json(['data' => []]))->searchByImage($image, shot: 'wide', limit: 3);
            foreach ([0, 1] as $n) {
                $body = (string) $this->request($n)->getBody();
                $this->assertStringStartsWith('multipart/form-data; boundary=', $this->request($n)->getHeaderLine('Content-Type'));
                preg_match_all('/ name="(\w+)"/', $body, $names);
                $this->assertSame(['image', 'shot', 'limit'], $names[1]);
                $this->assertStringContainsString('filename="image"', $body);
                $this->assertStringContainsString("\r\n\r\nJPEG!\r\n", $body);
            }
        }
        unlink($path);
    }

    public function test_an_image_search_needs_one_image(): void
    {
        $wrong = [
            fn (Filmstills $c) => $c->searchByImage(),
            fn (Filmstills $c) => $c->searchByImage('/tmp/a.jpg', 'https://example.com/a.jpg'),
            fn (Filmstills $c) => $c->searchByImage('/no/such/file.jpg'),
        ];
        foreach ($wrong as $call) {
            try {
                $call($this->client());
                $this->fail();
            } catch (InvalidArgumentException) {
                $this->assertSame([], $this->sent);
            }
        }
    }

    public function test_an_empty_folder_list_is_sent_and_no_list_is_not(): void
    {
        $client = $this->client(self::json(['id' => 'a']), self::json(['id' => 'a']));
        $client->save(self::SHOT, folders: []);
        $client->save(self::SHOT);
        $this->assertSame('{"folders":[]}', (string) $this->request(0)->getBody());
        $this->assertSame('{}', (string) $this->request(1)->getBody());
    }

    public function test_ids_stay_in_their_place(): void
    {
        $client = $this->client();
        $client->film('../saved?x=1');
        $this->assertSame('/api/v1/films/..%2Fsaved%3Fx%3D1', $this->request()->getUri()->getPath());
        $this->expectException(InvalidArgumentException::class);
        $client->film('..');
    }

    /** @return list<array{int, string, class-string<ApiException>}> */
    public static function refusals(): array
    {
        return [
            [400, 'bad_cursor', InvalidRequestException::class],
            [401, 'unauthenticated', AuthenticationException::class],
            [403, 'account_blocked', PermissionDeniedException::class],
            [404, 'film_not_found', NotFoundException::class],
            [409, 'folder_exists', InvalidRequestException::class],
            [410, 'frame_removed', NotFoundException::class],
            [422, 'validation_failed', InvalidRequestException::class],
            [429, 'account_paused', RateLimitException::class],
            [429, 'quota_exceeded', QuotaExceededException::class],
            [500, 'server_error', ServerException::class],
        ];
    }

    /** @param  class-string<ApiException>  $class */
    #[DataProvider('refusals')]
    public function test_refusals(int $status, string $code, string $class): void
    {
        try {
            $this->client(self::refusal($status, $code, 5))->search('neon');
            $this->fail();
        } catch (ApiException $e) {
            $this->assertSame($class, $e::class);
            $this->assertSame([$status, $code, 5.0, ['field' => 'q'], 'Sorry.'], [$e->status, $e->errorCode, $e->retryAfter, $e->details, $e->getMessage()]);
        }
        $this->assertCount(1, $this->sent, 'an error that will not go away must not be repeated');
    }

    public function test_an_answer_that_is_not_the_api(): void
    {
        foreach ([new Response(403, [], '<html>'), new Response(200, [], '<html>'), self::json(['other' => 1])] as $answer) {
            try {
                $this->client($answer)->folders();
                $this->fail();
            } catch (ApiException $e) {
                $this->assertSame('unexpected_response', $e->errorCode);
            }
        }
    }

    public function test_busy_is_repeated_after_the_wait_the_api_asks_for(): void
    {
        $this->client(self::refusal(429, 'too_many_at_once', 3), self::refusal(503, 'busy', 30), self::json(['data' => []]))->search('neon');
        $this->assertSame([3.0, 30.0], $this->slept);
    }

    public function test_gives_up(): void
    {
        $busy = self::refusal(503, 'busy', 1);
        try {
            $this->client($busy, $busy, $busy)->search('neon');
            $this->fail();
        } catch (ServerException) {
            $this->assertCount(3, $this->sent);
        }

        try {
            $this->client(self::refusal(429, 'rate_limited', 3600))->search('neon');
            $this->fail();
        } catch (RateLimitException) {
            $this->assertCount(1, $this->sent, 'a wait longer than maxRetryWait is left to the caller');
        }
    }

    public function test_a_broken_connection(): void
    {
        $this->client(self::broken(), self::json(['data' => []]))->folders();
        $this->assertCount(2, $this->sent);

        try {
            $this->client(self::broken())->orderClip(self::SHOT);
            $this->fail();
        } catch (ApiConnectionException) {
            $this->assertCount(1, $this->sent, 'an order may have gone through: it must not be sent twice');
        }
    }

    public function test_wait_for_clip(): void
    {
        $clip = fn (string $status, ?string $error = null) => self::json(['clip' => ['id' => 'clp_1', 'status' => $status, 'error' => $error, 'url' => 'https://filmstills.io/c/1.mp4']]);

        $done = $this->client($clip('queued'), $clip('running'), $clip('done'))->waitForClip('clp_1');
        $this->assertSame('https://filmstills.io/c/1.mp4', $done['url']);
        $this->assertSame([2.0, 2.0], $this->slept);

        try {
            $this->client($clip('failed', 'No video'))->waitForClip('clp_1');
            $this->fail();
        } catch (ClipException $e) {
            $this->assertSame('No video', $e->getMessage());
        }

        $this->expectException(ClipException::class);
        $this->client($clip('running'))->waitForClip('clp_1', timeout: 1);
    }

    public function test_download(): void
    {
        $link = 'https://filmstills.io/d/1.webp?signature=x';
        $client = $this->client(new Response(200, [], 'WEBP'), new Response(403, [], 'expired'), self::broken(), self::broken(), self::broken());
        $this->assertSame('WEBP', $client->download($link));
        $this->assertSame($link, (string) $this->request()->getUri());
        $this->assertFalse($this->request()->hasHeader('Authorization'));
        $this->assertSame('filmstills-php/'.Filmstills::VERSION, $this->request()->getHeaderLine('User-Agent'));

        foreach ([PermissionDeniedException::class, ApiConnectionException::class] as $class) {
            try {
                $client->download($link);
                $this->fail();
            } catch (FilmstillsException $e) {
                $this->assertSame($class, $e::class);
            }
        }
    }

    public function test_a_refused_or_broken_download_is_repeated(): void
    {
        $link = 'https://filmstills.io/d/1.webp?signature=x';
        $client = $this->client(self::refusal(429, 'too_many_at_once', 5), self::broken(), new Response(200, [], 'WEBP'));
        $this->assertSame('WEBP', $client->download($link));
        $this->assertCount(3, $this->sent);
        $this->assertSame(5.0, $this->slept[0]);

        $busy = self::refusal(429, 'too_many_at_once', 5);
        try {
            $this->client($busy, $busy, $busy)->download($link);
            $this->fail();
        } catch (RateLimitException $e) {
            $this->assertSame(['too_many_at_once', 5.0], [$e->errorCode, $e->retryAfter]);
            $this->assertCount(3, $this->sent);
        }

        try {
            $this->client(new Response(403, [], 'expired'))->download($link);
            $this->fail();
        } catch (PermissionDeniedException) {
            $this->assertCount(1, $this->sent, 'an expired link will not get better');
        }
    }

    public function test_paginate(): void
    {
        $pages = [self::json(['data' => [1, 2], 'next_cursor' => 'two']), self::json(['data' => [3], 'next_cursor' => null])];

        $client = $this->client(...$pages);
        $this->assertSame([1, 2, 3], iterator_to_array(Filmstills::paginate(fn ($cursor) => $client->search('neon', cursor: $cursor))));
        $this->assertSame([null, 'two'], [$this->query(0)['cursor'] ?? null, $this->query(1)['cursor'] ?? null]);

        $client = $this->client(...$pages);
        $this->assertCount(2, iterator_to_array(Filmstills::paginate(fn ($cursor) => $client->search('neon', cursor: $cursor), maxItems: 2)));
        $this->assertCount(1, $this->sent, 'a page nobody needs must not be spent');
    }

    public function test_the_api_key(): void
    {
        putenv('FILMSTILLS_API_KEY');
        try {
            new Filmstills;
            $this->fail();
        } catch (FilmstillsException $e) {
            $this->assertStringContainsString('FILMSTILLS_API_KEY', $e->getMessage());
        }

        putenv('FILMSTILLS_API_KEY=fs_env');
        $http = new Client(['handler' => $stack = HandlerStack::create(new MockHandler([self::json(['data' => []])]))]);
        $this->sent = [];
        $stack->push($this->recorder());
        $client = new Filmstills(http: $http);
        putenv('FILMSTILLS_API_KEY');
        $client->folders();

        $this->assertSame('Bearer fs_env', $this->request()->getHeaderLine('Authorization'));
        $new = new Filmstills('fs_secret');
        $this->assertStringNotContainsString('fs_secret', print_r($new, true).json_encode($new), 'the key does not leak into logs');
    }
}
