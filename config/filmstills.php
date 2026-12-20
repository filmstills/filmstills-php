<?php

declare(strict_types=1);

return [

    // Create a key at https://filmstills.io/account/api
    'key' => env('FILMSTILLS_API_KEY'),

    // Seconds to wait for an answer.
    'timeout' => 30,

    // How many times to repeat a request when the API is busy or the connection breaks.
    'max_retries' => 2,

    // The longest wait before a repeat, in seconds; when the API asks for more, the exception is thrown.
    'max_retry_wait' => 60,

];
