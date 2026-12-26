<?php

declare(strict_types=1);

namespace App\Identity;

/** Sends a sign-in code. SMS and WhatsApp services are connected in sprint 3. */
interface CodeSender
{
    /**
     * @param  ?string  $lang  Chosen on the page. Null: the one of the account
     * @return ?string The code itself, only when it may be shown on a test screen.
     */
    public function send(Phone $phone, string $code, ?string $lang = null): ?string;
}
