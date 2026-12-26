<?php

declare(strict_types=1);

return [
    // The browser keeps the last pages for the back button. On a shared computer the next person could read them.
    // Locked, and the key is thrown away at sign-out. See SignInController.
    'history' => ['encrypt' => true],
];
