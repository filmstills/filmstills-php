# Changelog

## 0.1.2

Security: with Guzzle 7, an API key with a line break, common when it is read from a file, was shown in full in the text of the exception, and so could get into logs. Spaces and line breaks around the key are now removed, and a key with characters that cannot be sent is refused when the client is created, with an exception that does not show the key. If your logs have the error `is not valid header value`, replace the key.

## 0.1.1

API 1.8.0: a line with no clean shot now comes back too, with a placeholder instead of a shot. Its `frame` has `placeholder: true`, `shot` and `light` are `unknown`, and its id opens nothing: check it before you download the still or order a clip.

## 0.1.0

First version: every method of API 1.7.1, with a service provider for Laravel.
