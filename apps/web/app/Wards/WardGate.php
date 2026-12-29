<?php

declare(strict_types=1);

namespace App\Wards;

use App\Access\Ability;
use App\Activity\ActivityLog;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Patients\Patient;
use App\Refusal;
use App\Updates\Updates;

/**
 * People who work on a ward open the patients of the ward where they are planned now. Only when the hospital turned it on, with its own rule.
 * Nobody is ever locked out: "I need it now" opens at once, with a reason, and somebody else looks at it later.
 */
final class WardGate
{
    public const string UPDATE = 'ward-access';

    /** @var array<string, ?WardAccessRule> */
    private array $written = [];

    /** @var array<string, ?list<string>> */
    private array $mine = [];

    public function __construct(private readonly WardBook $book, private readonly Updates $updates, private readonly ActivityLog $log, private readonly WardRules $rules) {}

    public function on(Centre $centre): bool
    {
        return $this->book->on($centre) && $this->updates->has(self::UPDATE, $centre);
    }

    /** Null: no rule counts here. */
    public function rule(Centre $centre): ?WardAccessRule
    {
        if (! array_key_exists($centre->id, $this->written)) {
            $rule = $this->on($centre) ? WardAccessRule::query()->orderByDesc('id')->first() : null;
            $this->written[$centre->id] = $rule?->on === true ? $rule : null;
        }

        return $this->written[$centre->id];
    }

    /** @return ?list<string> Wards of this person now. Null: all */
    public function wards(Centre $centre, StaffMember $me): ?array
    {
        if (array_key_exists($me->id, $this->mine)) {
            return $this->mine[$me->id];
        }

        $rule = $this->rule($centre);

        return $this->mine[$me->id] = $rule === null || self::free($rule, $me) ? null : array_values(WardDuty::query()->where('staff_member_id', $me->id)->whereNull('off_at')
            ->where('from_at', '<=', now()->addMinutes($rule->before_minutes))->where('until_at', '>', now()->subMinutes($rule->after_minutes))->distinct()->pluck('ward_id')->map(strval(...))->all());
    }

    public static function free(WardAccessRule $rule, StaffMember $m): bool
    {
        return array_intersect($rule->always, $m->roles) !== [];
    }

    /** May this ward stand on a list with names? A place that nobody has chosen yet is everybody's. */
    public function shows(Centre $centre, StaffMember $me, ?string $ward): bool
    {
        $mine = $this->wards($centre, $me);

        return $mine === null || $ward === null || in_array($ward, $mine, true);
    }

    /**
     * The closed door, or null when it is open.
     *
     * @param  'patient'|'stay'|'admission'|'coming'  $kind
     * @return ?array{patient: string, ward: ?string}
     */
    public function shut(Centre $centre, StaffMember $me, string $kind, string $id): ?array
    {
        if ($this->wards($centre, $me) === null) {
            return null;
        }

        $at = $this->place($kind, $id);

        return $at === null || $this->shows($centre, $me, $at['ward']) || $this->opened($me, $at['patient']) ? null : $at;
    }

    /** Has a stay, or had one a short time ago: notes and late results still need somebody. */
    public function known(string $patient): bool
    {
        return Stay::query()->where('patient_id', $patient)->where(fn ($q) => $q->whereIn('state', ['asked', 'in'])->orWhere(fn ($q) => $q->where('state', 'gone')->where('ended_at', '>', now()->subDays($this->rules->filesDays))))->exists();
    }

    /** "I need it now". */
    public function open(Centre $centre, StaffMember $me, string $patient, string $why): void
    {
        $rule = $this->rule($centre) ?? throw new Refusal('Nothing is closed for you.');
        $of = Patient::query()->withoutGlobalScope('real')->findOrFail($patient);
        $door = $this->shut($centre, $me, 'patient', $of->id) ?? $this->last($of->id);

        // Tapped twice.
        if ($door === null || $this->opened($me, $of->id)) {
            return;
        }

        WardOpening::create(['patient_id' => $of->id, 'ward_id' => $door['ward'], 'staff_member_id' => $me->id, 'why' => $why, 'until_at' => now()->addMinutes($rule->open_minutes)]);
        $this->log->centre($me, 'ward.opened', ['person' => $of->name()], patientId: $of->id);
    }

    /** Openings of others that nobody has looked at. */
    public function waiting(Centre $centre, StaffMember $me): int
    {
        return $me->may(Ability::CheckOpenings) && $this->on($centre) ? WardOpening::query()->where('staff_member_id', '<>', $me->id)->whereNotIn('id', OpeningLook::query()->select('opening_id'))->count() : 0;
    }

    private function opened(StaffMember $me, string $patient): bool
    {
        return WardOpening::query()->where(['staff_member_id' => $me->id, 'patient_id' => $patient])->where('until_at', '>', now())->exists();
    }

    /** @return ?array{patient: string, ward: ?string} Null: not on a ward, so no ward decides */
    private function place(string $kind, string $id): ?array
    {
        if ($kind === 'patient') {
            $stay = Stay::query()->where('patient_id', $id)->whereIn('state', ['asked', 'in'])->first();

            return $stay === null ? null : ['patient' => $id, 'ward' => $this->ward($stay)];
        }

        $of = $kind === 'admission' ? Admission::query()->find($id) : null;
        $plan = match (true) {
            $kind === 'coming' => StayPlan::query()->find($id), $of !== null && $of->stay_id === null => StayPlan::query()->find($of->plan_id), default => null
        };
        $stayId = $kind === 'stay' ? $id : ($of->stay_id ?? $plan?->stay_id);
        $stay = $stayId === null ? null : Stay::query()->find($stayId);

        return match (true) {
            $stay !== null => ['patient' => $stay->patient_id, 'ward' => $this->ward($stay)],
            $plan !== null => ['patient' => $plan->patient_id, 'ward' => $plan->ward_id],
            // Not there: the page itself says so.
            default => null,
        };
    }

    /** Where somebody lies, or lay last, or should go. */
    private function ward(Stay $stay): ?string
    {
        $bed = BedTime::query()->where('stay_id', $stay->id)->orderByRaw('until_at is null desc')->orderByDesc('until_at')->orderByDesc('id')->value('bed_id');

        return $bed === null ? $stay->ward_id : (string) Bed::query()->whereKey($bed)->value('ward_id');
    }

    /** @return ?array{patient: string, ward: ?string} A stay that is over, or a day that is planned */
    private function last(string $patient): ?array
    {
        $stay = Stay::query()->where('patient_id', $patient)->orderByDesc('asked_at')->orderByDesc('id')->first();
        $plan = $stay === null ? StayPlan::query()->where('patient_id', $patient)->orderByDesc('day')->orderByDesc('id')->first() : null;

        return match (true) {
            $stay !== null => ['patient' => $patient, 'ward' => $this->ward($stay)], $plan !== null => ['patient' => $patient, 'ward' => $plan->ward_id], default => null
        };
    }
}
