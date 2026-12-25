<?php

declare(strict_types=1);

namespace App\Sharing;

/** What can be shared, for how long, and the fixed words. The same file feeds website and apps. */
final readonly class ShareRules
{
    public int $minutes;

    /** @var array<string, string> */
    public array $shows;

    /** @var array<int, string> */
    public array $hours;

    /** @var array<string, string> */
    public array $reasons;

    /** @var array<string, string> */
    public array $known;

    public function __construct(string $file)
    {
        /** @var array{minutes: int, shows: array<string, string>, hours: array<int, string>, reasons: array<string, string>, known: array<string, string>} $rules */
        $rules = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        [$this->minutes, $this->shows, $this->hours, $this->reasons, $this->known] = [$rules['minutes'], $rules['shows'], $rules['hours'], $rules['reasons'], $rules['known']];
    }
}
