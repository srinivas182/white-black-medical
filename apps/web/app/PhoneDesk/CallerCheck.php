<?php

declare(strict_types=1);

namespace App\PhoneDesk;

use App\Country\Country;
use App\Identity\Phone;
use App\Patients\Patient;
use App\Patients\SearchMarks;
use InvalidArgumentException;

/** Name, birth date and one more fact, as the caller says them. They have to fit exactly one file. */
final readonly class CallerCheck
{
    public function __construct(private SearchMarks $marks) {}

    public function who(string $name, string $born, string $kind, string $value, Country $country): ?Patient
    {
        $words = $this->marks->typed($name);

        // One name alone is too little.
        if (count($words) < 2) {
            return null;
        }

        $found = Patient::query()->where('birth_mark', $this->marks->of('birth', $born))->whereRaw('name_marks @> ?::text[]', ['{'.implode(',', $words).'}'])->limit(20)->get()
            ->filter(fn (Patient $p): bool => ! $p->unchecked && $this->whole($p, $name) && $this->fits($p, $kind, $value, $country));

        return $found->count() === 1 ? $found->first() : null;
    }

    public function phoneMark(string $phone): string
    {
        return $this->marks->of('phone', $phone);
    }

    /** Whole names, not only the beginning. */
    private function whole(Patient $p, string $name): bool
    {
        return array_diff(SearchMarks::words($name), SearchMarks::words($p->name())) === [];
    }

    private function fits(Patient $p, string $kind, string $value, Country $country): bool
    {
        $said = (string) preg_replace('/[^A-Z0-9]/', '', strtoupper($value));
        $end = fn (?string $kept): bool => $kept !== null && strlen($said) === 4 && strlen($kept) >= 4 && hash_equals(substr((string) preg_replace('/[^A-Z0-9]/', '', strtoupper($kept)), -4), $said);

        return match ($kind) {
            'id' => $end($p->id_number),
            'aid' => $end($p->medical_aid['member'] ?? null),
            'file' => $said !== '' && hash_equals((string) $p->file_number, ltrim($said, '0')),
            'phone' => $this->samePhone($p->phone, $value, $country),
            default => false,
        };
    }

    private function samePhone(?string $kept, string $value, Country $country): bool
    {
        try {
            return $kept !== null && hash_equals($kept, (string) Phone::from($value, $country->code));
        } catch (InvalidArgumentException) {
            return false;
        }
    }
}
