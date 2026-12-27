<?php

declare(strict_types=1);

namespace App\Employers;

use App\Activity\ActivityLog;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Identity\Account;
use App\Identity\Phone;
use App\Look\Looks;
use App\Messages\Messenger;
use App\Refusal;
use App\Start\PracticeGate;
use App\Updates\Updates;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Lets an employer in, and its people. The agreement itself is made on paper, by the centre. */
final readonly class EmployerDesk
{
    public const string UPDATE = 'employers';

    public function __construct(private EmployerRules $rules, private Updates $updates, private ActivityLog $log, private PracticeGate $practice, private Messenger $messenger, private Looks $looks) {}

    public function on(Centre $centre): bool
    {
        return $this->updates->has(self::UPDATE, $centre) && ! $this->practice->isHere();
    }

    /** @param  array{name: string, contact: string, address: ?string, vat_number: ?string, agreed_on: string, until: string, pay_days: int, checks: list<array{name: string, cents: int, vat_kind: string}>}  $about */
    public function open(array $about, Centre $centre, StaffMember $me): Employer
    {
        $this->look($about, $centre);
        $employer = Employer::create([...$about, 'checks' => $this->keyed($about['checks']), 'made_by' => $me->id]);
        $this->log->centre($me, 'employer.open', ['name' => $employer->name]);

        return $employer;
    }

    /** @param  array{name: string, contact: string, address: ?string, vat_number: ?string, agreed_on: string, until: string, pay_days: int, checks: list<array{name: string, cents: int, vat_kind: string}>}  $about */
    public function change(string $id, array $about, Centre $centre, StaffMember $me): void
    {
        $this->look($about, $centre);
        DB::transaction(function () use ($id, $about, $me): void {
            $employer = Employer::query()->lockForUpdate()->findOrFail($id);
            $employer->state === 'on' || throw new Refusal('This employer is stopped. Let it in again as a new one.');
            // Days that are planned keep the price that was agreed when they were made.
            $employer->update([...$about, 'checks' => $this->keyed($about['checks'])]);
            $this->log->centre($me, 'employer.change', ['name' => $employer->name]);
        });
    }

    public function stop(string $id, string $why, StaffMember $me): void
    {
        DB::transaction(function () use ($id, $why, $me): void {
            $employer = Employer::query()->lockForUpdate()->findOrFail($id);

            if ($employer->state === 'on') {
                $employer->update(['state' => 'stopped', 'stopped_at' => now(), 'stopped_why' => $why]);
                DB::table('employer_doors')->where('employer_id', $employer->id)->delete();
                $this->log->centre($me, 'employer.stop', ['name' => $employer->name]);
            }
        });
    }

    /** With an own sign-in. The same phone number again: seven new days. */
    public function invite(string $id, Phone $phone, string $name, Centre $centre, StaffMember $me): EmployerPerson
    {
        return DB::transaction(function () use ($id, $phone, $name, $centre, $me): EmployerPerson {
            $employer = $this->current($id, $centre);
            $account = Account::forPhone($phone);
            $person = EmployerPerson::query()->firstOrNew(['employer_id' => $employer->id, 'account_id' => $account->id]);
            $person->exists && $person->state === 'active' && throw new Refusal('This person has access already.');
            $person->fill(['name' => $name, 'phone' => (string) $phone, 'state' => 'invited', 'invited_at' => now()])->save();
            DB::table('employer_doors')->insertOrIgnore(['id' => (string) str()->uuid7(), 'account_id' => $account->id, 'for_centre_id' => $centre->id, 'employer_id' => $employer->id, 'created_at' => now()]);
            $this->messenger->toStaff('employer_invited', ['name' => $name, 'centre' => $this->looks->of($centre)->messageName(), 'days' => (string) $this->rules->number('invitationDays'), 'link' => route('sign-in')], (string) $phone);
            $this->log->centre($me, 'employer.invite', ['name' => $employer->name, 'person' => $name]);

            return $person;
        });
    }

    /** The next click of this person is refused. */
    public function stopPerson(string $id, StaffMember $me): void
    {
        $person = EmployerPerson::query()->findOrFail($id);
        $this->end($person);
        $this->log->centre($me, 'employer.person_stop', ['name' => Employer::query()->findOrFail($person->employer_id)->name, 'person' => $person->name]);
    }

    public function end(EmployerPerson $person): void
    {
        $person->update(['state' => 'stopped']);
        DB::table('employer_doors')->where(['account_id' => $person->account_id, 'employer_id' => $person->employer_id])->delete();
    }

    public function mayEnter(EmployerPerson $person): bool
    {
        return $person->state === 'active' || ($person->state === 'invited' && $person->invited_at->copy()->addDays($this->rules->number('invitationDays'))->isFuture());
    }

    /** An employer whose agreement counts today. */
    public function current(string $id, Centre $centre): Employer
    {
        $employer = Employer::query()->findOrFail($id);
        $employer->now($this->today($centre)) === 'on' || throw new Refusal('The agreement with this employer has ended.');

        return $employer;
    }

    public function today(Centre $centre): string
    {
        return Country::of($centre->country)->today()->toDateString();
    }

    /** @param  array{agreed_on: string, until: string, checks: list<array{name: string, cents: int, vat_kind: string}>, ...}  $about */
    private function look(array $about, Centre $centre): void
    {
        $today = $this->today($centre);
        $about['agreed_on'] > $today && throw new Refusal('First sign the agreement with them. Then write down its day.');
        ($about['until'] < $today || $about['until'] > Carbon::parse($today)->addMonthsNoOverflow($this->rules->number('mostMonths'))->toDateString()) && throw new Refusal('Choose a last day in the next 12 months. After that you decide again.');

        foreach ($about['checks'] as $check) {
            $this->rules->tellsIllness($check['name']) && throw new Refusal("\"{$check['name']}\" says too much. The employer reads it on the invoice. Use a plain name, for example Health check for work.");
        }
    }

    /**
     * @param  list<array{name: string, cents: int, vat_kind: string}>  $checks
     * @return list<array{key: string, name: string, cents: int, vat_kind: string}>
     */
    private function keyed(array $checks): array
    {
        return array_map(fn (array $c, int $i): array => ['key' => (string) ($i + 1), 'name' => $c['name'], 'cents' => $c['cents'], 'vat_kind' => $c['vat_kind']], $checks, array_keys($checks));
    }
}
