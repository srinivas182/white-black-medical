<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Identity\Phone;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use InvalidArgumentException;

/** A phone number of the country that we can send to. */
final class PhoneNumber implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        try {
            Phone::from(is_string($value) ? $value : '', config()->string('platform.country'));
        } catch (InvalidArgumentException) {
            $fail('Type a mobile phone number, for example '.Phone::example().'.');
        }
    }
}
