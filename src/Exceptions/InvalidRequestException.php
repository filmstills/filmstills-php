<?php

declare(strict_types=1);

namespace Filmstills\Exceptions;

/** 400, 409 or 422: something in the request is wrong; details['field'] names it when known. */
class InvalidRequestException extends ApiException {}
