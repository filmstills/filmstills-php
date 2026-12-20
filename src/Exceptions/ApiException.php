<?php

declare(strict_types=1);

namespace Filmstills\Exceptions;

/** The API answered with an error: errorCode is stable and meant for programs, the message is for people. */
class ApiException extends FilmstillsException
{
    /**
     * @param  array<string, mixed>  $details
     * @param  float|null  $retryAfter  seconds to wait before another try, when the API said so
     */
    final public function __construct(
        public readonly int $status,
        public readonly string $errorCode,
        string $message,
        public readonly array $details = [],
        public readonly ?float $retryAfter = null,
    ) {
        parent::__construct($message, $status);
    }

    /** @internal */
    public static function from(int $status, mixed $body, ?float $retryAfter): self
    {
        $error = is_array($body) && is_array($body['error'] ?? null) ? $body['error'] : [];
        $code = is_string($error['code'] ?? null) ? $error['code'] : 'unexpected_response';
        $message = is_string($error['message'] ?? null) ? $error['message'] : "The API answered {$status}.";
        $details = is_array($error['details'] ?? null) ? $error['details'] : [];

        $class = match (true) {
            $code === 'quota_exceeded' => QuotaExceededException::class,
            $status === 401 => AuthenticationException::class,
            $status === 403 => PermissionDeniedException::class,
            $status === 404, $status === 410 => NotFoundException::class,
            $status === 400, $status === 409, $status === 422 => InvalidRequestException::class,
            $status === 429 => RateLimitException::class,
            $status >= 500 => ServerException::class,
            default => self::class,
        };

        return new $class($status, $code, $message, $details, $retryAfter);
    }
}
