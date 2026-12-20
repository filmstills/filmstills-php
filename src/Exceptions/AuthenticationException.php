<?php

declare(strict_types=1);

namespace Filmstills\Exceptions;

/** 401: no API key, or the key is wrong or revoked. */
class AuthenticationException extends ApiException {}
