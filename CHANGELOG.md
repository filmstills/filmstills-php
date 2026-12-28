# Changelog

## 0.1.6

API 1.10.1: up to 3 parallel downloads of images 960 px and wider per account.

- `download()` tries again, like any other request, when a download is refused because too many run at once, when the site is busy, and when the connection breaks. Before, it failed at the first refusal. The same link is used, so it is not another download of your plan.
- The error of a refused download has the code and the message of the answer.

## 0.1.5

API 1.10.0: what your account has left.

- New method `limits()`: how many calls, searches, searches by image and by dialogue, downloads and clips of your plan are used and left, and when each resets. It is free and works when the quota is used up. In `limit`, `null` means no limit and 0 means not in your plan.

## 0.1.4

API 1.9.0: who is in the shot.

- `frame($id, faces: true)` adds `people`: where each face is. `names: true` also adds the actor and the character. Names have a daily limit: past it `person` is empty, `named` is true and `people_note` says so.
- New argument `actor` in `search` and `filmFrames`: only shots with this actor, by name or slug. Only on Pro ×10, otherwise the API answers 403 `actor_filter_not_in_plan`.

## 0.1.3

API 1.8.2. `thumbnail_url`, `preview_url` and 480 px links now open in scripts and on servers too, for at least 24 hours after the answer (in a browser, still 30 to 31 days); before, only browsers could open them. The color filter of `search` now finds every shot of that color in the catalog, not only the closest matches. No new methods or arguments.

## 0.1.2

Security: with Guzzle 7, an API key with a line break, common when it is read from a file, was shown in full in the text of the exception, and so could get into logs. Spaces and line breaks around the key are now removed, and a key with characters that cannot be sent is refused when the client is created, with an exception that does not show the key. If your logs have the error `is not valid header value`, replace the key.

## 0.1.1

API 1.8.0: a line with no clean shot now comes back too, with a placeholder instead of a shot. Its `frame` has `placeholder: true`, `shot` and `light` are `unknown`, and its id opens nothing: check it before you download the still or order a clip.

## 0.1.0

First version: every method of API 1.7.1, with a service provider for Laravel.
