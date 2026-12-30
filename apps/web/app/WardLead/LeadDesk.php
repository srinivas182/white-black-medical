<?php

declare(strict_types=1);

namespace App\WardLead;

use App\Activity\ActivityLog;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Refusal;
use App\Updates\Updates;
use App\Wards\DutyDesk;
use App\Wards\Stay;
use App\Wards\Ward;
use App\Wards\WardBook;
use App\Wards\WardDuty;
use App\Wards\WardShift;

/**
 * The work of a ward manager. The program counts and shows. It orders nobody to come, and it never says that a ward is safe.
 *
 * @phpstan-import-type Body from LeadRule
 */
final readonly class LeadDesk
{
    public const string UPDATE = 'ward-lead';

    public function __construct(private WardBook $book, private Updates $updates, private LeadLimits $limits, private DutyDesk $duties, private ActivityLog $log) {}

    public function on(Centre $centre): bool
    {
        return $this->book->on($centre) && $this->updates->has(self::UPDATE, $centre);
    }

    /**
     * @param  'care'|'risk'  $kind
     * @param  Body  $body
     */
    public function write(string $kind, ?string $replaces, array $body, StaffMember $me): void
    {
        $this->book->alone(function () use ($kind, $replaces, $body, $me): void {
            // There is only one rule for care. A new one is always a new version of it.
            $old = $kind === 'care' ? LeadRule::care() : ($replaces === null ? null : LeadRule::query()->where('kind', 'risk')->whereNotNull('signed_at')->whereNull('off_at')->findOrFail($replaces));
            $drafts = LeadRule::query()->where('kind', $kind)->whereNull('signed_at')->whereNull('off_at');
            $kind === 'care' ? $drafts->update(['off_by' => $me->id, 'off_at' => now()]) : ($old === null || $drafts->where('root_id', $old->root_id)->update(['off_by' => $me->id, 'off_at' => now()]));
            $kind === 'risk' && $old === null && LeadRule::query()->where('kind', 'risk')->whereNull('off_at')->count() >= $this->limits->number('mostRisks') && throw new Refusal('Too many risks. Take one away first.');
            LeadRule::create(['kind' => $kind, 'root_id' => $old->root_id ?? (string) str()->uuid(), 'body' => $body, 'made_by' => $me->id]);
            $this->log->centre($me, 'lead.rule_written', ['what' => self::title($kind, $body)]);
        });
    }

    public function sign(string $id, StaffMember $me): void
    {
        $this->book->alone(function () use ($id, $me): void {
            $rule = LeadRule::query()->whereNull('off_at')->findOrFail($id);
            $rule->signed_at === null || throw new Refusal('This is signed already.');
            $rule->made_by !== $me->id || throw new Refusal('Somebody else has to read and sign what you wrote.');
            LeadRule::query()->where('root_id', $rule->root_id)->whereNotNull('signed_at')->whereNull('off_at')->update(['off_by' => $me->id, 'off_at' => now()]);
            $rule->update(['signed_by' => $me->id, 'signed_at' => now()]);
            $this->log->centre($me, 'lead.rule_signed', ['what' => self::title($rule->kind, $rule->body)]);
        });
    }

    public function off(string $id, StaffMember $me): void
    {
        $this->book->alone(function () use ($id, $me): void {
            $rule = LeadRule::query()->whereNull('off_at')->findOrFail($id);
            $rule->update(['off_by' => $me->id, 'off_at' => now()]);
            $this->log->centre($me, 'lead.rule_off', ['what' => self::title($rule->kind, $rule->body)]);
        });
    }

    public function level(string $stayId, string $level, string $key, StaffMember $me): void
    {
        $this->book->alone(function () use ($stayId, $level, $key, $me): void {
            $stay = $this->here($stayId);
            $rule = LeadRule::care() ?? throw new Refusal('Your hospital has not written the levels of care yet.');
            in_array($level, array_column($rule->body['levels'] ?? [], 'key'), true) || throw new Refusal('This level is not there any more. Load the page again.');
            $this->mark($stay, $rule, 'level', $level, null, $key, $me) && $this->log->centre($me, 'lead.level', [], patientId: $stay->patient_id);
        });
    }

    /** @param  'on'|'look'|'off'  $kind */
    public function risk(string $stayId, string $root, string $kind, string $words, string $key, StaffMember $me): void
    {
        $this->book->alone(function () use ($stayId, $root, $kind, $words, $key, $me): void {
            $stay = $this->here($stayId);
            $last = StayMark::query()->where(['stay_id' => $stay->id, 'root_id' => $root])->orderByDesc('id')->first();
            $rule = LeadRule::query()->where(['kind' => 'risk', 'root_id' => $root])->whereNotNull('signed_at')->whereNull('off_at')->first() ?? ($kind === 'on' || $last === null ? abort(404) : LeadRule::query()->findOrFail($last->rule_id));

            if (StayMark::query()->where('key', $key)->exists()) {
                return;
            }

            $open = $last !== null && $last->kind !== 'off';
            $kind === 'on' && $open && throw new Refusal('This risk stands there already.');
            $kind !== 'on' && ! $open && throw new Refusal('Somebody has ended this risk. Load the page again.');
            $this->mark($stay, $rule, $kind, null, $words, $key, $me);
            $this->log->centre($me, "lead.risk_{$kind}", ['what' => (string) ($rule->body['name'] ?? '')], patientId: $stay->patient_id);
        });
    }

    /** Somebody who is planned is not here, or came after all. Why is nobody's question on this page. */
    public function came(string $duty, bool $here, string $key, StaffMember $me): void
    {
        $this->book->alone(function () use ($duty, $here, $key, $me): void {
            $d = WardDuty::query()->whereNull('off_at')->findOrFail($duty);
            $d->until_at->isPast() && throw new Refusal('This shift is over. It stays as it was.');
            $this->line($d->ward_id, $d->shift_id, $d->day, $here ? 'here' : 'absent', $d->staff_member_id, null, $key, $me) && $this->log->centre($me, $here ? 'lead.here' : 'lead.absent', ['person' => (string) StaffMember::query()->find($d->staff_member_id)?->name]);
        });
    }

    /**
     * Somebody was asked to come. A yes plans this person, with all the checks of the plan.
     *
     * @param  'asked'|'yes'|'no'  $kind
     * @return string What the planner should know. Empty: nothing
     */
    public function asked(string $ward, string $shift, string $day, string $person, string $kind, string $key, Country $country, StaffMember $me): string
    {
        return $this->book->alone(function () use ($ward, $shift, $day, $person, $kind, $key, $country, $me): string {
            $who = StaffMember::query()->where('status', 'active')->findOrFail($person);
            $this->open($ward, $shift, $day, $country);

            if (! $this->line($ward, $shift, $day, $kind, $who->id, null, $key, $me)) {
                return '';
            }

            $this->log->centre($me, "lead.{$kind}", ['person' => $who->name]);

            return $kind === 'yes' ? $this->duties->plan($ward, $shift, $day, $who->id, false, $country, $me) : '';
        });
    }

    public function note(string $ward, string $shift, string $day, string $words, string $key, Country $country, StaffMember $me): void
    {
        $this->book->alone(function () use ($ward, $shift, $day, $words, $key, $country, $me): void {
            $this->open($ward, $shift, $day, $country);
            $this->line($ward, $shift, $day, 'note', null, $words, $key, $me) && $this->log->centre($me, 'lead.note', ['what' => (string) Ward::query()->find($ward)?->name]);
        });
    }

    /** @param  Body  $body */
    private static function title(string $kind, array $body): string
    {
        return $kind === 'care' ? 'levels of care' : (string) ($body['name'] ?? '');
    }

    private function open(string $ward, string $shift, string $day, Country $country): void
    {
        Ward::query()->where('active', true)->findOrFail($ward);
        DutyDesk::hours(WardShift::query()->where('active', true)->findOrFail($shift), $day, $country)[1]->isPast() && throw new Refusal('This shift is over.');
    }

    private function here(string $id): Stay
    {
        $stay = Stay::query()->findOrFail($id);

        return $stay->state === 'in' ? $stay : throw new Refusal($stay->state === 'asked' ? 'This person has no bed yet.' : 'This stay is over.');
    }

    private function mark(Stay $stay, LeadRule $rule, string $kind, ?string $level, ?string $words, string $key, StaffMember $me): bool
    {
        return StayMark::query()->where('key', $key)->doesntExist() && StayMark::create(['stay_id' => $stay->id, 'rule_id' => $rule->id, 'root_id' => $rule->root_id, 'kind' => $kind, 'level' => $level, 'words' => $words, 'key' => $key, 'made_by' => $me->id])->exists;
    }

    private function line(string $ward, string $shift, string $day, string $kind, ?string $staff, ?string $words, string $key, StaffMember $me): bool
    {
        return LeadLine::query()->where('key', $key)->doesntExist() && LeadLine::create(['ward_id' => $ward, 'shift_id' => $shift, 'day' => $day, 'kind' => $kind, 'staff_id' => $staff, 'words' => $words, 'key' => $key, 'made_by' => $me->id])->exists;
    }
}
