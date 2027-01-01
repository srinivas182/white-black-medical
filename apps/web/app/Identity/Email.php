<?php

declare(strict_types=1);

namespace App\Identity;

use InvalidArgumentException;
use Stringable;

/** An email address as a second way to the same account. The phone number stays the first one. */
final readonly class Email implements Stringable
{
    private function __construct(private string $address) {}

    public static function from(string $typed): self
    {
        $address = mb_strtolower(trim($typed));

        if (strlen($address) > 190 || filter_var($address, FILTER_VALIDATE_EMAIL) === false) {
            throw new InvalidArgumentException('This is not an email address we can use.');
        }

        return new self($address);
    }

    /** Finds it without storing it in the clear. */
    public function index(): string
    {
        return hash_hmac('sha256', "email:{$this->address}", config()->string('platform.phone_index_key'));
    }

    public function masked(): string
    {
        [$name, $place] = explode('@', $this->address, 2);

        return mb_substr($name, 0, 1)."***@{$place}";
    }

    public function __toString(): string
    {
        return $this->address;
    }
}
