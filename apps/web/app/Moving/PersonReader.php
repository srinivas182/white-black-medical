<?php

declare(strict_types=1);

namespace App\Moving;

use App\Country\Country;
use App\Country\IdNumbers;
use App\Identity\Phone;
use App\Patients\SouthAfricanId;
use Illuminate\Support\Carbon;
use InvalidArgumentException;

/** One line of the old list, as a person. The same rules as at the desk. The words never repeat what stands in the line. */
final readonly class PersonReader
{
    private const array SEX = ['f' => 'female', 'female' => 'female', 'vrou' => 'female', 'vroulik' => 'female', 'v' => 'female', 'w' => 'female', 'woman' => 'female', 'm' => 'male', 'male' => 'male', 'man' => 'male', 'manlik' => 'male', 'other' => 'other', 'x' => 'other'];

    /**
     * @param  list<string>  $cells
     * @param  list<?string>  $fields
     * @return array{person: array<string, mixed>, wrong: list<string>, look: list<string>} look: saved, but something was left out
     */
    public function read(array $cells, array $fields, string $order, string $today, string $country): array
    {
        $get = function (string $field) use ($cells, $fields): string {
            $at = array_search($field, $fields, true);

            return $at === false ? '' : str($cells[$at] ?? '')->squish()->toString();
        };
        $wrong = $look = [];
        [$first, $last] = $this->name($get);
        $first === '' && $wrong[] = 'The first name is missing.';
        $last === '' && $wrong[] = 'The last name is missing.';
        [$kind, $id, $born, $sex] = ['none', null, $this->day($get('birth_date'), $order, $today), self::SEX[mb_strtolower($get('sex'))] ?? null];
        // Excel cuts the zero in front.
        $typed = mb_strtoupper(IdNumbers::clean($get('id_number')));
        $own = Country::of($country)->id['kind'] ?? '';
        $typed = $own === 'za' && preg_match('/^\d{11,12}$/', $typed) === 1 && SouthAfricanId::isValid(str_pad($typed, 13, '0', STR_PAD_LEFT)) ? str_pad($typed, 13, '0', STR_PAD_LEFT) : $typed;

        if ($own === 'za' && SouthAfricanId::isValid($typed)) {
            [$kind, $id] = ['za', $typed];
            $born ??= $get('birth_date') === '' ? $this->bornOf($typed, $today) : null;
            $sex ??= (int) $typed[6] >= 5 ? 'male' : 'female';
            $born !== null && ! SouthAfricanId::matchesBirthDate($typed, $born) && $wrong[] = 'The birth date does not fit the ID number.';
        } elseif ($typed !== '' && $own !== '' && IdNumbers::mistake(Country::of($country), $own, $typed) === null) {
            [$kind, $id] = [$own, $typed];
        } elseif ($typed !== '') {
            $wrong[] = 'The ID number has a mistake.';
        } elseif (preg_match('/[A-Za-z0-9]{4,}/', $get('passport')) === 1) {
            [$kind, $id] = ['passport', mb_strtoupper(mb_substr(IdNumbers::clean($get('passport')), 0, 30))];
        }

        $born === null && $wrong[] = $get('birth_date') === '' ? 'The birth date is missing.' : 'The birth date cannot be read, or lies in the future.';
        $sex === null && $wrong[] = 'Female or male is missing.';
        $phone = null;

        if ($get('phone') !== '') {
            // Here too Excel cuts the zero in front.
            $number = (string) preg_replace('/[\s().-]/', '', $get('phone'));

            try {
                $phone = (string) Phone::from(Phone::withFront($number, $country), $country);
            } catch (InvalidArgumentException) {
                $look[] = 'The phone number has a mistake and is left out.';
            }
        }

        $aid = null;

        if ($get('scheme') !== '' && ! in_array(mb_strtolower($get('scheme')), ['none', 'private', 'cash', 'geen', 'no', '-', 'n/a'], true)) {
            $get('member') === '' ? $look[] = 'The member number is missing, so the medical aid is left out.' : $aid = ['scheme' => mb_substr($get('scheme'), 0, 80), 'plan' => mb_substr($get('plan'), 0, 80), 'member' => mb_substr($get('member'), 0, 40), 'dependant' => mb_substr($get('dependant'), 0, 5)];
        }

        return ['person' => ['first' => mb_substr($first, 0, 80), 'last' => mb_substr($last, 0, 80), 'born' => $born ?? '', 'sex' => $sex ?? '', 'kind' => $kind, 'id' => $id, 'phone' => $phone, 'aid' => $aid, 'old' => mb_substr($get('old_number'), 0, 40)], 'wrong' => $wrong, 'look' => $look];
    }

    /**
     * @param  callable(string): string  $get
     * @return array{string, string}
     */
    private function name(callable $get): array
    {
        $clean = fn (string $n): string => preg_match('/\p{L}/u', $n) === 1 ? trim((string) preg_replace('/^(mr|mrs|ms|miss|dr|prof|mnr|mev|me)\.?\s+/iu', '', $n)) : '';

        if ($get('full_name') === '') {
            return [$clean($get('first_name')), $clean($get('last_name'))];
        }

        $all = $clean($get('full_name'));

        // "Khumalo, Sipho" or "Sipho Khumalo". "Van der Merwe" stays together.
        if (str_contains($all, ',')) {
            [$last, $first] = array_map(trim(...), explode(',', $all, 2));

            return [$clean($first), $last];
        }

        return preg_match('/^(.+?)\s+((?:van|von|de|du|der|den|le|la)\s.+|\S+)$/iu', $all, $m) === 1 ? [$m[1], $m[2]] : [$all, ''];
    }

    private function day(string $typed, string $order, string $today): ?string
    {
        $typed = trim((string) preg_replace('/[T ]\d{1,2}:\d{2}.*$/', '', $typed));

        if (preg_match('/^(\d{4})(\d{2})(\d{2})$/', $typed, $m) === 1 || preg_match('/^(\d{4})\D(\d{1,2})\D(\d{1,2})$/', $typed, $m) === 1) {
            return $this->real((int) $m[1], (int) $m[2], (int) $m[3], $today);
        }

        if (preg_match('/^(\d{1,2})\D(\d{1,2})\D(\d{4}|\d{2})$/', $typed, $m) === 1) {
            [$d, $mo] = $order === 'mdy' ? [(int) $m[2], (int) $m[1]] : [(int) $m[1], (int) $m[2]];

            // Two numbers for a year can be a grandmother or a baby. A person has to say which.
            return strlen($m[3]) === 4 ? $this->real((int) $m[3], $mo, $d, $today) : null;
        }

        if (preg_match('/^(\d{1,2})[\s-]([A-Za-z]{3,9})\.?[\s-](\d{4})$/', $typed, $m) === 1) {
            $month = array_search(strtolower(substr($m[2], 0, 3)), ['jan', 'feb', 'mar', 'apr', 'may', 'jun', 'jul', 'aug', 'sep', 'oct', 'nov', 'dec'], true);

            return $month === false ? null : $this->real((int) $m[3], $month + 1, (int) $m[1], $today);
        }

        return null;
    }

    private function real(int $year, int $month, int $day, string $today): ?string
    {
        $out = sprintf('%04d-%02d-%02d', $year, $month, $day);

        return checkdate($month, $day, $year) && $out > '1900-01-01' && $out <= $today ? $out : null;
    }

    /** The century does not stand in the number. Somebody over 100 is rarer than a child, but both exist: then the older one is wrong more often. */
    private function bornOf(string $id, string $today): ?string
    {
        [$y, $m, $d] = [(int) substr($id, 0, 2), (int) substr($id, 2, 2), (int) substr($id, 4, 2)];
        $new = $this->real(2000 + $y, $m, $d, $today);
        $old = $this->real(1900 + $y, $m, $d, $today);

        // Both are possible: only when somebody is over about 100 or a child. Then a person has to look.
        return $new !== null && $old !== null && Carbon::parse($old)->diffInYears(Carbon::parse($today)) < 105 ? null : ($new ?? $old);
    }
}
