<?php

declare(strict_types=1);

namespace App\Booking;

use App\Identity\Account;
use App\Identity\NewOwner;
use App\Identity\Person;
use App\Patients\Patient;
use App\Privacy\AccountEvents;
use App\Refusal;
use App\Tenancy\CentreContext;
use Illuminate\Support\Facades\DB;

/**
 * For somebody who typed a wrong birth date when they joined. The desk of a centre looks at the ID and gives a code.
 * The code opens the door only when the name of the file is a name of this family and the dates nearly fit. It corrects the birth date.
 */
final readonly class DoorCode
{
    public function __construct(private CentreContext $context, private AccountEvents $events, private NewOwner $newOwner) {}

    public function open(Account $account, string $code): void
    {
        $found = DB::table('connect_codes')->where('fingerprint', IdentityCheck::fingerprint($code))->where('ends_at', '>', now())->first();
        $wrong = new Refusal('This code does not fit. Ask the desk for a new one, and to check your name in the file.');

        if ($found === null) {
            throw $wrong;
        }

        [$name, $born] = $this->context->run((string) $found->for_centre_id, function () use ($found): array {
            $file = Patient::query()->findOrFail((string) $found->patient_id);

            return [self::plain("{$file->first_name} {$file->last_name}"), $file->birth_date];
        });
        $person = $account->people()->oldest()->orderBy('id')->get()->first(fn (Person $p): bool => self::plain("{$p->first_name} {$p->last_name}") === $name);

        // The same name is not enough: a new owner of the number can have it too. A typing mistake leaves most of the date right.
        if ($person === null || ! self::nearly($person->birth_date, $born)) {
            throw $wrong;
        }

        DB::table('connect_codes')->where('fingerprint', $found->fingerprint)->delete();

        if ($person->birth_date !== $born) {
            $person->update(['birth_date' => $born]);
            CareLink::query()->where('person_id', $person->id)->update(['sees_all' => false]);
        }

        $this->newOwner->stop($account);
        $this->events->add($account, 'door_code', ['person' => $person->first_name]);
    }

    /** Two of day, month and year are right, or day and month changed places. */
    private static function nearly(string $typed, string $paper): bool
    {
        [$a, $b] = [explode('-', $typed), explode('-', $paper)];

        return count(array_intersect_assoc($a, $b)) >= 2 || ($a[0] === $b[0] && $a[1] === $b[2] && $a[2] === $b[1]);
    }

    private static function plain(string $name): string
    {
        return (string) preg_replace('/[^\p{L}]+/u', ' ', mb_strtolower(trim($name)));
    }
}
