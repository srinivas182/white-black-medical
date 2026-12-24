<?php

declare(strict_types=1);

return [
    /*
     | Clickable test screens. They hold made-up people only and have no sign-in.
     | Off by default; never turn them on in production.
     */
    'demo' => (bool) env('PLATFORM_DEMO', false),
];
