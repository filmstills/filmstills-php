# filmstills for PHP and Laravel

Official client for the [filmstills](https://filmstills.io/?utm_source=packagist) API: search reference shots from real films by description, by image or by a line of dialogue, and get stills and short clips.

```bash
composer require filmstills/filmstills-php
```

PHP 8.3 or newer; Laravel 12 and 13 are supported, but not required. Create an API key at [filmstills.io/account/api](https://filmstills.io/account/api); the free plan includes the API.

## Quick start

```php
use Filmstills\Filmstills;

$client = new Filmstills(); // reads FILMSTILLS_API_KEY, or pass apiKey: 'fs_…'

$results = $client->search('neon rain at night', shot: 'wide', light: 'low_key', limit: 10);
foreach ($results['data'] as $shot) {
    echo $shot['film']['title'] ?? '', ' ', $shot['timecode'], ' ', $shot['url'], "\n";
}

// Save the first one, 1280 px wide
$link = $client->image($results['data'][0]['id'], width: 1280);
file_put_contents('shot.webp', $client->download($link['url']));
```

Describe in English what one frame shows: people, objects, place, light, framing.

## Laravel

Add the key to `.env`, and the client is in the container:

```ini
FILMSTILLS_API_KEY=fs_…
```

```php
use Filmstills\Filmstills;

class MoodboardController
{
    public function __invoke(Filmstills $filmstills)
    {
        $results = $filmstills->search('empty diner at night');

        return view('moodboard', ['shots' => $results['data']]);
    }
}
```

In tests, replace it with `$this->mock(Filmstills::class)`. To change the timeout or the number of repeats, publish the config: `php artisan vendor:publish --tag=filmstills-config`.

## More

```php
// By image: a path, an uploaded file or a public link
$client->searchByImage('reference.jpg', limit: 20);
$client->searchByImage(url: 'https://example.com/reference.jpg');

// By a line of dialogue, with a clip of the whole line
$line = $client->lines("you're gonna need a bigger boat")['data'][0];
if ($line['frame']['placeholder'] ?? false) { // no clean shot at that line: nothing to download or cut
    echo 'No shot at ', $line['timecode'], "\n";
} else {
    $order = $client->orderClip($line['frame']['id'], time: $line['time'], end: $line['end']);
    $clip = $client->waitForClip($order['id']);
    file_put_contents('line.mp4', $client->download($clip['url']));
}

// More like this shot
$client->similar('1RNJ47E65GH2BH8VGS9ZM5H3BV');

// Films
$client->film('blade-runner-2049-2017');
$client->filmFrames('blade-runner-2049-2017');

// Who is in the shot: a box for each face, the actor and the character
foreach ($client->frame('1RNJ47E65GH2BH8VGS9ZM5H3BV', names: true)['people'] ?? [] as $face) {
    echo $face['person']['name'] ?? 'not named', ' ', $face['character'] ?? '', "\n";
}

// Only shots with an actor (Pro ×10)
$client->search('close-up, neon light', actor: 'ryan-gosling');
$client->filmFrames('blade-runner-2049-2017', actor: 'ryan-gosling');

// Every page, one by one (each page is one call of your plan)
$shots = Filmstills::paginate(fn ($cursor) => $client->search('empty diner', cursor: $cursor), maxItems: 100);
foreach ($shots as $shot) {
    echo $shot['url'], "\n";
}

// Your saved shots
$folder = $client->createFolder('Neon nights');
$client->save('1RNJ47E65GH2BH8VGS9ZM5H3BV', folders: [$folder['id']]);
```

Answers are arrays with the fields of the [API reference](https://filmstills.io/docs/api); PHPStan and editors know their shapes.

## Errors

```php
use Filmstills\Exceptions\ApiException;
use Filmstills\Exceptions\QuotaExceededException;

try {
    $client->search('neon rain at night');
} catch (QuotaExceededException $e) {
    echo 'Used up until ', $e->details['resets_at'];
} catch (ApiException $e) {
    echo $e->status, ' ', $e->errorCode, ' ', $e->getMessage();
}
```

| Exception | When |
|---|---|
| `InvalidRequestException` | 400, 409, 422: something in the request is wrong |
| `AuthenticationException` | 401: no key, or a wrong one |
| `PermissionDeniedException` | 403 |
| `NotFoundException` | 404, 410: no such shot, film, clip or folder |
| `RateLimitException` | 429: too many requests |
| `QuotaExceededException` | 429: your plan is used up for now (a kind of `RateLimitException`) |
| `ServerException` | 5xx |
| `ApiConnectionException` | no answer |
| `ClipException` | a clip failed or was not ready in time |

All of them are `FilmstillsException`. When the API is busy or the connection breaks, the client tries again, twice by default: `new Filmstills(maxRetries: 0)` turns this off.

## Limits

Calls, searches, downloads and clips count against [your plan](https://filmstills.io/pricing). The API takes up to 60 requests a minute, up to 3 searches at a time and up to 3 parallel downloads of images 960 px and wider.

What your account has left, and when it resets; asking is free and works when the quota is used up:

```php
$left = $client->limits()['limits']['downloads'];
echo $left['remaining'] ?? 'no limit', ', resets at ', $left['resets_at'] ?? 'never', "\n";
```

## Other ways in

- [filmstills for Python](https://github.com/filmstills/filmstills-python)
- [filmstills for JavaScript and TypeScript](https://github.com/filmstills/filmstills-js)
- [MCP server](https://filmstills.io/api) for Claude, ChatGPT, Cursor and other assistants

## License

MIT, for this client. Film stills belong to their rights holders; see the [terms](https://filmstills.io/terms).
