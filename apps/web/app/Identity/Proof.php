<?php

declare(strict_types=1);

namespace App\Identity;

/** One way to show who somebody is. */
enum Proof: string
{
    case Password = 'password';
    /** To the phone or the email */
    case Code = 'code';
    /** An authenticator app, or a recovery code */
    case App = 'app';
    /** Fingerprint, face or the lock of a device of their own. Two things at once: the device, and the person. */
    case Key = 'key';
    /** They said before that this device is their own */
    case Device = 'device';
}
