<?php

declare(strict_types=1);

namespace Filmstills\Exceptions;

/** 429 quota_exceeded: the plan's calls, searches, downloads or clips are used up until details['resets_at']. */
class QuotaExceededException extends RateLimitException {}
