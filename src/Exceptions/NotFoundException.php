<?php

declare(strict_types=1);

namespace Filmstills\Exceptions;

/** 404 or 410: there is no such shot, film, clip or folder, or it was removed. */
class NotFoundException extends ApiException {}
