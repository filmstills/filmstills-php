# Releasing

A release is needed when the API changes (`openapi.json`) or the client itself does, not with every release of the site.

1. `composer generate -- --fetch` takes the live API description and rewrites `src/Types.php`. Tests fail until new methods and parameters are added to `src/Filmstills.php`.
2. Raise `VERSION` in `src/Filmstills.php` and describe the change in `CHANGELOG.md`.
3. Merge to `main`, wait for the tests, then push the tag: `git tag v0.1.0 && git push origin v0.1.0`.

Packagist takes versions from the tags of this repository; nothing is uploaded.
