<?php

declare(strict_types=1);

return [
    // The API answers to app tokens only. The website has its own session and does not use the API.
    'stateful' => [],
    'guard' => [],
    // Each token has its own end date, see AppToken::DAYS.
    'expiration' => null,
    // Lets scanners of public code find a leaked token.
    'token_prefix' => 'bwm_',
];
