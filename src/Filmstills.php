<?php

declare(strict_types=1);

namespace Filmstills;

use Closure;
use Filmstills\Exceptions\ApiConnectionException;
use Filmstills\Exceptions\ApiException;
use Filmstills\Exceptions\ClipException;
use Filmstills\Exceptions\FilmstillsException;
use Generator;
use GuzzleHttp\Client;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\GuzzleException;
use InvalidArgumentException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamInterface;
use SensitiveParameter;
use SensitiveParameterValue;
use SplFileInfo;

/**
 * Client of the filmstills API. Answers are arrays with the fields of the API reference: https://filmstills.io/docs/api
 *
 * @phpstan-import-type SearchResults from Types
 * @phpstan-import-type ImageSearchResults from Types
 * @phpstan-import-type SimilarShots from Types
 * @phpstan-import-type Lines from Types
 * @phpstan-import-type ShotDetails from Types
 * @phpstan-import-type ImageLink from Types
 * @phpstan-import-type Clip from Types
 * @phpstan-import-type Films from Types
 * @phpstan-import-type Film from Types
 * @phpstan-import-type FilmShots from Types
 * @phpstan-import-type SavedShot from Types
 * @phpstan-import-type SavedShots from Types
 * @phpstan-import-type RemovedShot from Types
 * @phpstan-import-type Folder from Types
 * @phpstan-import-type DeletedFolder from Types
 * @phpstan-import-type AccountLimits from Types
 */
class Filmstills
{
    public const VERSION = '0.1.6';

    private const USER_AGENT = 'filmstills-php/'.self::VERSION;

    /** Worth another try: the request was refused before any work was done. */
    private const RETRY_CODES = ['rate_limited', 'too_many_at_once', 'busy'];

    /** Wrapped, so that dumps and error pages do not show it. */
    private readonly SensitiveParameterValue $apiKey;

    private readonly string $baseUrl;

    private readonly ClientInterface $http;

    /**
     * @param  string|null  $apiKey  defaults to the FILMSTILLS_API_KEY environment variable
     * @param  float  $timeout  seconds to wait for an answer
     * @param  int  $maxRetries  how many times to repeat a request when the API is busy or the connection breaks
     * @param  float  $maxRetryWait  the longest wait before a repeat, in seconds; when the API asks for more, the exception is thrown
     * @param  ClientInterface|null  $http  another Guzzle client, for tests and proxies
     */
    public function __construct(
        #[SensitiveParameter] ?string $apiKey = null,
        string $baseUrl = 'https://filmstills.io/api/v1',
        private readonly float $timeout = 30,
        private readonly int $maxRetries = 2,
        private readonly float $maxRetryWait = 60,
        ?ClientInterface $http = null,
    ) {
        $apiKey = $apiKey ?: ($_SERVER['FILMSTILLS_API_KEY'] ?? $_ENV['FILMSTILLS_API_KEY'] ?? getenv('FILMSTILLS_API_KEY'));
        $this->apiKey = new SensitiveParameterValue(self::checkKey(is_string($apiKey) ? $apiKey : ''));
        $this->baseUrl = rtrim($baseUrl, '/');
        $this->http = $http ?? new Client;
    }

    // Search

    /**
     * Finds shots by a description in English of what one frame shows.
     *
     * @param  'closeup'|'medium'|'wide'|null  $shot  shot size, by faces in the frame
     * @param  'low_key'|'normal'|'high_key'|null  $light  low_key is dark, high_key is bright
     * @param  string|list<string>|null  $color  one color or two: red, orange, yellow, green, teal, blue, purple, pink, brown; or bw, alone
     * @param  '0'|'1'|'2'|'3+'|null  $faces  exactly this many faces in the frame
     * @param  '1.33'|'1.66'|'1.78'|'1.85'|'2.0'|'2.39'|null  $aspect
     * @param  'film'|'animation'|'series'|null  $kind  film is live action
     * @param  '1930'|'1940'|'1950'|'1960'|'1970'|'1980'|'1990'|'2000'|'2010'|'2020'|null  $decade
     * @param  string|null  $film  film slug: search inside one film
     * @param  int|null  $limit  results per page, 1–60, 40 by default
     * @param  string|null  $cursor  next_cursor from the previous page
     * @param  string|null  $actor  name or slug: only shots with this actor (Pro ×10 only)
     * @return SearchResults
     */
    public function search(
        string $q,
        ?string $shot = null,
        ?string $light = null,
        string|array|null $color = null,
        ?string $faces = null,
        ?string $aspect = null,
        ?string $kind = null,
        ?string $decade = null,
        ?string $film = null,
        ?int $limit = null,
        ?string $cursor = null,
        ?string $actor = null,
    ): array {
        return $this->call('GET', '/search', query: compact('q', 'shot', 'light', 'color', 'faces', 'aspect', 'kind', 'decade', 'film', 'actor', 'limit', 'cursor'));
    }

    /**
     * Finds shots that look like an image: pass either a JPEG, PNG or WebP file up to 5 MB, or a public link to one.
     *
     * @param  string|SplFileInfo|StreamInterface|null  $image  a path, a file (an uploaded one too) or a stream
     * @param  string|null  $url  a public link to the image
     * @param  'closeup'|'medium'|'wide'|null  $shot  shot size, by faces in the frame
     * @param  'low_key'|'normal'|'high_key'|null  $light  low_key is dark, high_key is bright
     * @param  string|list<string>|null  $color  one color or two: red, orange, yellow, green, teal, blue, purple, pink, brown; or bw, alone
     * @param  '0'|'1'|'2'|'3+'|null  $faces  exactly this many faces in the frame
     * @param  '1.33'|'1.66'|'1.78'|'1.85'|'2.0'|'2.39'|null  $aspect
     * @param  'film'|'animation'|'series'|null  $kind  film is live action
     * @param  '1930'|'1940'|'1950'|'1960'|'1970'|'1980'|'1990'|'2000'|'2010'|'2020'|null  $decade
     * @param  string|null  $film  film slug: search inside one film
     * @param  int|null  $limit  1–120, 40 by default
     * @return ImageSearchResults
     */
    public function searchByImage(
        string|SplFileInfo|StreamInterface|null $image = null,
        ?string $url = null,
        ?string $shot = null,
        ?string $light = null,
        string|array|null $color = null,
        ?string $faces = null,
        ?string $aspect = null,
        ?string $kind = null,
        ?string $decade = null,
        ?string $film = null,
        ?int $limit = null,
    ): array {
        if (($image === null) === ($url === null)) {
            throw new InvalidArgumentException('Pass either image or url.');
        }

        $filters = compact('shot', 'light', 'color', 'faces', 'aspect', 'kind', 'decade', 'film', 'limit');
        if ($image === null) {
            return $this->call('POST', '/search/image', json: [...self::fields($filters), 'url' => $url]);
        }

        $form = [['name' => 'image', 'contents' => self::contents($image), 'filename' => 'image']];
        foreach (self::fields($filters) as $name => $value) {
            $form[] = ['name' => $name, 'contents' => (string) $value];
        }

        return $this->call('POST', '/search/image', form: $form);
    }

    /**
     * Finds where a line of dialogue is spoken, in English, and the shot on screen.
     * No clean shot at that line: its frame has placeholder: true, and the id of that frame opens nothing.
     *
     * @param  string|null  $film  film slug: search inside one film
     * @param  int|null  $limit  results per page, 1–50, 20 by default
     * @param  string|null  $cursor  next_cursor from the previous page
     * @return Lines
     */
    public function lines(string $q, ?string $film = null, ?int $limit = null, ?string $cursor = null): array
    {
        return $this->call('GET', '/lines', query: compact('q', 'film', 'limit', 'cursor'));
    }

    /**
     * Shots that look like this one, from any film.
     *
     * @param  'closeup'|'medium'|'wide'|null  $shot  shot size, by faces in the frame
     * @param  'low_key'|'normal'|'high_key'|null  $light  low_key is dark, high_key is bright
     * @param  string|list<string>|null  $color  one color or two: red, orange, yellow, green, teal, blue, purple, pink, brown; or bw, alone
     * @param  '0'|'1'|'2'|'3+'|null  $faces  exactly this many faces in the frame
     * @param  '1.33'|'1.66'|'1.78'|'1.85'|'2.0'|'2.39'|null  $aspect
     * @param  'film'|'animation'|'series'|null  $kind  film is live action
     * @param  '1930'|'1940'|'1950'|'1960'|'1970'|'1980'|'1990'|'2000'|'2010'|'2020'|null  $decade
     * @param  string|null  $film  film slug: search inside one film
     * @param  int|null  $limit  1–60, 24 by default
     * @return SimilarShots
     */
    public function similar(
        string $frameId,
        ?string $shot = null,
        ?string $light = null,
        string|array|null $color = null,
        ?string $faces = null,
        ?string $aspect = null,
        ?string $kind = null,
        ?string $decade = null,
        ?string $film = null,
        ?int $limit = null,
    ): array {
        return $this->call('GET', '/frames/'.self::segment($frameId).'/similar', query: compact('shot', 'light', 'color', 'faces', 'aspect', 'kind', 'decade', 'film', 'limit'));
    }

    // Shots and clips

    /**
     * One shot with its film and its neighbours. Lists already carry each shot: do not fetch them one by one.
     *
     * @param  bool|null  $faces  adds people: where each face is
     * @param  bool|null  $names  adds people with the actor and the character of each face; names have a daily limit, and people_note says when it is used up
     * @return ShotDetails
     */
    public function frame(string $frameId, ?bool $faces = null, ?bool $names = null): array
    {
        return $this->call('GET', '/frames/'.self::segment($frameId), query: compact('faces', 'names'));
    }

    /**
     * A link to the image: 480, 960 (default), 1280 or 1920 px wide. Above 480 px it counts as a download.
     *
     * @param  480|960|1280|1920|null  $width
     * @return ImageLink
     */
    public function image(string $frameId, ?int $width = null): array
    {
        return $this->call('GET', '/frames/'.self::segment($frameId).'/image', query: ['w' => $width]);
    }

    /**
     * Orders a clip of the shot; for a line of dialogue pass its time and end. It may not be ready yet.
     *
     * @param  'mp4'|'gif'|'webm'|null  $format  mp4 by default
     * @param  float|null  $time  start of a line in seconds, from lines()
     * @param  float|null  $end  end of the line in seconds, from lines()
     * @return Clip
     */
    public function orderClip(string $frameId, ?string $format = null, ?float $time = null, ?float $end = null): array
    {
        return $this->call('POST', '/frames/'.self::segment($frameId).'/clips', json: compact('format', 'time', 'end'), unwrap: 'clip');
    }

    /**
     * The state of an ordered clip. Asking about a clip that is not ready is free.
     *
     * @return Clip
     */
    public function clip(string $clipId): array
    {
        return $this->call('GET', '/clips/'.self::segment($clipId), unwrap: 'clip');
    }

    /**
     * Waits until the clip is ready and returns it with its url.
     *
     * @param  float  $timeout  seconds to wait in total
     * @param  float  $interval  seconds between two questions
     * @return Clip
     *
     * @throws ClipException when the clip failed or took too long
     */
    public function waitForClip(string $clipId, float $timeout = 120, float $interval = 2): array
    {
        $deadline = microtime(true) + $timeout;
        while (true) {
            $clip = $this->clip($clipId);
            if ($clip['status'] === 'done') {
                return $clip;
            }
            if ($clip['status'] === 'failed') {
                throw new ClipException($clip['error'] ?? 'The clip could not be made.');
            }
            if (microtime(true) + $interval > $deadline) {
                throw new ClipException("Clip {$clipId} is not ready after {$timeout} s; ask again later with clip().");
            }
            $this->sleep($interval);
        }
    }

    /**
     * The file behind a link from image(), 960 px or wider, or from a clip. The API key is not sent. Thumbnails and
     * previews are for showing to people: the site may refuse them to programs.
     *
     * @return string the bytes of the file
     */
    public function download(string $url): string
    {
        for ($attempt = 0; ; $attempt++) {
            try {
                [$response, $file] = $this->send('GET', $url, ['headers' => ['User-Agent' => self::USER_AGENT]]);
                if ($response->getStatusCode() === 200) {
                    return $file;
                }
                $error = self::refusal($response, json_decode($file, true));
            } catch (ApiConnectionException $error) {
            }

            $this->waitOrThrow($error, 'GET', $attempt);
        }
    }

    // Films

    /**
     * The catalog.
     *
     * @param  string|null  $letter  first letter of the English title without the article: A–Z, or # for the rest
     * @param  int|null  $decade  1900 … 2020
     * @param  'film'|'animation'|'series'|null  $kind  film is live action
     * @param  'title'|'frames'|'year'|null  $sort  title by default; frames: most shots first; year: newest first
     * @param  int|null  $limit  results per page, 1–100, 50 by default
     * @param  string|null  $cursor  next_cursor from the previous page
     * @return Films
     */
    public function films(
        ?string $letter = null,
        ?int $decade = null,
        ?string $kind = null,
        ?string $sort = null,
        ?int $limit = null,
        ?string $cursor = null,
    ): array {
        return $this->call('GET', '/films', query: compact('letter', 'decade', 'kind', 'sort', 'limit', 'cursor'));
    }

    /**
     * A film and its numbers: shot length, aspect ratio, palette and more.
     *
     * @return Film
     */
    public function film(string $slug): array
    {
        return $this->call('GET', '/films/'.self::segment($slug));
    }

    /**
     * The best shots of a film.
     *
     * @param  int|null  $limit  results per page, 1–100, 24 by default
     * @param  string|null  $cursor  next_cursor from the previous page
     * @param  string|null  $actor  name or slug: all shots of this actor in the film, in story order (Pro ×10 only)
     * @return FilmShots
     */
    public function filmFrames(string $slug, ?int $limit = null, ?string $cursor = null, ?string $actor = null): array
    {
        return $this->call('GET', '/films/'.self::segment($slug).'/frames', query: compact('actor', 'limit', 'cursor'));
    }

    // Saved shots and folders

    /**
     * Your saved shots, newest first; with folder, only the shots of that folder.
     *
     * @param  int|null  $limit  results per page, 1–100, 50 by default
     * @param  string|null  $cursor  next_cursor from the previous page
     * @return SavedShots
     */
    public function saved(?int $folder = null, ?int $limit = null, ?string $cursor = null): array
    {
        return $this->call('GET', '/saved', query: compact('folder', 'limit', 'cursor'));
    }

    /**
     * Saves a shot. With folders, puts it in exactly these folders; without, its folders stay as they are.
     *
     * @param  list<int>|null  $folders
     * @return SavedShot
     */
    public function save(string $frameId, ?array $folders = null): array
    {
        return $this->call('PUT', '/saved/'.self::segment($frameId), json: compact('folders'));
    }

    /**
     * Takes a shot out of your saved shots and every folder.
     *
     * @return RemovedShot
     */
    public function unsave(string $frameId): array
    {
        return $this->call('DELETE', '/saved/'.self::segment($frameId));
    }

    /**
     * Your folders.
     *
     * @return list<Folder>
     */
    public function folders(): array
    {
        return $this->call('GET', '/folders', unwrap: 'data');
    }

    /**
     * Creates a folder, or returns the one you already have with this name.
     *
     * @return Folder
     */
    public function createFolder(string $name): array
    {
        return $this->call('POST', '/folders', json: compact('name'));
    }

    /**
     * Renames a folder.
     *
     * @return Folder
     */
    public function renameFolder(int $folderId, string $name): array
    {
        return $this->call('PATCH', "/folders/{$folderId}", json: compact('name'));
    }

    /**
     * Deletes a folder; its shots stay saved.
     *
     * @return DeletedFolder
     */
    public function deleteFolder(int $folderId): array
    {
        return $this->call('DELETE', "/folders/{$folderId}");
    }

    /**
     * Adds a shot to a folder, saving it if needed.
     *
     * @return SavedShot
     */
    public function addToFolder(int $folderId, string $frameId): array
    {
        return $this->call('PUT', "/folders/{$folderId}/frames/".self::segment($frameId));
    }

    /**
     * Takes a shot out of a folder; it stays saved.
     *
     * @return SavedShot
     */
    public function removeFromFolder(int $folderId, string $frameId): array
    {
        return $this->call('DELETE', "/folders/{$folderId}/frames/".self::segment($frameId));
    }

    // Account

    /**
     * What your account has left: calls, searches, downloads and clips, and when each resets. Free, and works when the
     * quota is used up. In limit, null means no limit and 0 means not in your plan.
     *
     * @return AccountLimits
     */
    public function limits(): array
    {
        return $this->call('GET', '/limits');
    }

    // Pages

    /**
     * Goes through the items of every page: paginate(fn ($cursor) => $client->search('neon rain', cursor: $cursor), 200).
     * Works with search, lines, films, filmFrames and saved. Each page is one call of your plan.
     *
     * @template Item
     *
     * @param  Closure(string|null): array{data: list<Item>, next_cursor: string|null, ...}  $page
     * @return Generator<int, Item, void, void>
     */
    public static function paginate(Closure $page, ?int $maxItems = null): Generator
    {
        $cursor = null;
        $count = 0;
        while ($maxItems === null || $count < $maxItems) {
            $answer = $page($cursor);
            foreach ($answer['data'] as $item) {
                yield $count++ => $item;
                if ($count === $maxItems) {
                    return;
                }
            }
            $cursor = $answer['next_cursor'];
            if ($cursor === null) {
                return;
            }
        }
    }

    // Requests

    /** The key, fit for a header. Guzzle puts a header it cannot send in its error: the key must not get there. */
    private static function checkKey(#[SensitiveParameter] string $key): string
    {
        $key = trim($key);
        if ($key === '') {
            throw new FilmstillsException('No API key: pass apiKey or set FILMSTILLS_API_KEY. Get a key at https://filmstills.io/account/api');
        }
        if (! preg_match('/^[\x20-\x7e]+$/D', $key)) {
            throw new FilmstillsException('The API key has characters that no key has, such as a line break inside it or a letter that is not Latin. Check apiKey or FILMSTILLS_API_KEY.');
        }

        return $key;
    }

    /**
     * @param  array<string, mixed>  $query
     * @param  array<string, mixed>|null  $json
     * @param  list<array{name: string, contents: string, filename?: string}>|null  $form
     * @param  string|null  $unwrap  the only field of the answer worth returning
     */
    private function call(string $method, string $path, array $query = [], ?array $json = null, ?array $form = null, ?string $unwrap = null): mixed
    {
        $options = ['headers' => [
            'Accept' => 'application/json',
            'Authorization' => 'Bearer '.$this->apiKey->getValue(),
            'User-Agent' => self::USER_AGENT,
        ]];
        if ($query = self::fields($query)) {
            $options['query'] = $query;
        }
        if ($json !== null) {
            $options['json'] = (object) array_filter($json, fn ($value) => $value !== null);
        }
        if ($form !== null) {
            $options['multipart'] = $form;
        }

        for ($attempt = 0; ; $attempt++) {
            try {
                [$response, $text] = $this->send($method, $this->baseUrl.$path, $options);
                $status = $response->getStatusCode();
                $answer = json_decode($text, true);
                if ($status >= 200 && $status < 300 && is_array($answer) && ($unwrap === null || isset($answer[$unwrap]))) {
                    return $unwrap === null ? $answer : $answer[$unwrap];
                }
                $error = self::refusal($response, $answer);
            } catch (ApiConnectionException $error) {
            }

            $this->waitOrThrow($error, $method, $attempt);
        }
    }

    private static function refusal(ResponseInterface $response, mixed $answer): ApiException
    {
        $wait = $response->getHeaderLine('Retry-After');

        return ApiException::from($response->getStatusCode(), $answer, is_numeric($wait) ? (float) $wait : null);
    }

    /** Waits before another try; throws the error when there should be none. */
    private function waitOrThrow(ApiException|ApiConnectionException $error, string $method, int $attempt): void
    {
        $delay = $attempt < $this->maxRetries ? $this->retryDelay($error, $method, $attempt) : null;
        if ($delay === null) {
            throw $error;
        }
        $this->sleep($delay);
    }

    /**
     * @param  array<string, mixed>  $options
     * @return array{ResponseInterface, string}
     */
    private function send(string $method, string $url, array $options): array
    {
        try {
            $response = $this->http->request($method, $url, [...$options, 'timeout' => $this->timeout, 'http_errors' => false]);

            return [$response, (string) $response->getBody()];
        } catch (GuzzleException $e) {
            throw new ApiConnectionException('Could not reach filmstills: '.$e->getMessage(), previous: $e);
        }
    }

    /** Seconds to wait before another try, or null when there should be none. */
    private function retryDelay(ApiException|ApiConnectionException $error, string $method, int $attempt): ?float
    {
        $safe = $method !== 'POST'; // a POST may have worked before the connection broke
        $refusal = $error instanceof ApiException ? $error : null;
        $again = $refusal
            ? in_array($refusal->errorCode, self::RETRY_CODES, true) || ($safe && in_array($refusal->status, [502, 503, 504], true))
            : $safe;

        if (! $again) {
            return null;
        }
        if ($refusal?->retryAfter !== null) {
            return $refusal->retryAfter <= $this->maxRetryWait ? $refusal->retryAfter : null;
        }

        return min($this->maxRetryWait, 0.5 * 2 ** $attempt * (1 + mt_rand() / mt_getrandmax() / 4));
    }

    /** @internal tests replace it */
    protected function sleep(float $seconds): void
    {
        usleep((int) ($seconds * 1_000_000));
    }

    /**
     * Set values only, a list of colors as "teal,orange".
     *
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private static function fields(array $values): array
    {
        return array_map(
            fn ($value) => is_array($value) ? implode(',', $value) : $value,
            array_filter($values, fn ($value) => $value !== null),
        );
    }

    /** One part of a path. Never lets an id reach another endpoint. */
    private static function segment(string $value): string
    {
        if (trim($value, '.') === '') {
            throw new InvalidArgumentException('Not a valid id: "'.$value.'".');
        }

        return rawurlencode($value);
    }

    private static function contents(string|SplFileInfo|StreamInterface $image): string
    {
        if ($image instanceof StreamInterface) {
            return (string) $image;
        }

        $path = $image instanceof SplFileInfo ? $image->getPathname() : $image;
        $bytes = is_file($path) ? file_get_contents($path) : false;
        if ($bytes === false) {
            throw new InvalidArgumentException("Cannot read the image: {$path}");
        }

        return $bytes;
    }
}
