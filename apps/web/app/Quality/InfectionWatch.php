<?php

declare(strict_types=1);

namespace App\Quality;

use App\Access\Ability;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Look\Looks;
use App\Messages\Messenger;
use App\Patients\Patient;
use App\Refusal;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Infections that somebody wrote down. We count, compare with the time before, and remind. We name no illness, decide nothing about a person,
 * and never report anything by ourselves.
 */
final readonly class InfectionWatch
{
    public function __construct(private QualityRules $rules, private Messenger $messenger, private Looks $looks) {}

    /** @param  array{name: string, least: int, days: int, report: int, active: bool}  $data */
    public function kind(?InfectionKind $old, array $data): InfectionKind
    {
        InfectionKind::query()->whereRaw('lower(name) = ?', [mb_strtolower($data['name'])])->when($old !== null, fn ($q) => $q->whereKeyNot($old?->id))->exists() && throw ValidationException::withMessages(['name' => 'This one is on the list already.']);
        $kind = $old ?? new InfectionKind;
        $kind->fill($data)->save();

        return $kind;
    }

    /** @param  array{kind_id: string, who: string, patient_id: ?string, began_on: string, sure: bool, from: string, place: string, apart: bool, words: string}  $data */
    public function add(array $data, string $key, Centre $centre, StaffMember $me): Infection
    {
        return DB::transaction(function () use ($data, $key, $centre, $me): Infection {
            $first = Infection::query()->where('key', $key)->first();

            if ($first !== null) {
                return $first;
            }

            $today = Country::of($centre->country)->today()->toDateString();
            $kind = InfectionKind::query()->where('active', true)->lockForUpdate()->findOrFail($data['kind_id']);
            $data['began_on'] > $today && throw ValidationException::withMessages(['began' => 'This day has not come yet.']);

            if ($data['who'] === 'patient') {
                $patient = Patient::query()->findOrFail($data['patient_id'] ?? '');
                Infection::query()->where(['kind_id' => $kind->id, 'patient_id' => $patient->id, 'wrong' => false])->whereNull('over_on')->exists() && throw new Refusal('This patient is on the list with this infection already.');
            }

            $made = Infection::create([...$data, 'patient_id' => $data['who'] === 'patient' ? $data['patient_id'] : null, 'words' => $data['words'] === '' ? null : $data['words'], 'report' => $kind->report, 'made_by' => $me->id, 'key' => $key]);
            $this->look($kind, $today, $centre);

            return $made;
        });
    }

    /** The official report is made at the NICD. Here stands only that somebody did it. */
    public function reported(string $id, string $number, StaffMember $me): void
    {
        DB::transaction(function () use ($id, $number, $me): void {
            $one = Infection::query()->lockForUpdate()->findOrFail($id);
            $one->reported_at === null || throw new Refusal('This was reported already.');
            $one->update(['reported_at' => now(), 'reported_by' => $me->id, 'report_number' => $number === '' ? null : $number]);
        });
    }

    public function end(string $id, bool $wrong, string $today): void
    {
        DB::transaction(function () use ($id, $wrong, $today): void {
            $one = Infection::query()->lockForUpdate()->findOrFail($id);
            $one->over_on === null || throw new Refusal('This one is closed already.');
            $one->update(['over_on' => $today, 'wrong' => $wrong, 'apart' => false]);
        });
    }

    public function closeAlarm(string $id, string $words, StaffMember $me): void
    {
        DB::transaction(function () use ($id, $words, $me): void {
            $alarm = InfectionAlarm::query()->lockForUpdate()->findOrFail($id);
            $alarm->over_at === null || throw new Refusal('Somebody has closed this already.');
            QualityTask::query()->where('alarm_id', $alarm->id)->whereNull('done_at')->exists() && throw new Refusal('A task for this is not done yet.');
            $alarm->update(['over_at' => now(), 'over_by' => $me->id, 'words' => $words]);
        });
    }

    /** @return array{now: int, usual: float, more: bool} How many in the last days, and how many usually in the same number of days */
    public function compare(InfectionKind $kind, string $today): array
    {
        $times = $this->rules->infection('compareTimes');
        $from = Carbon::parse($today)->subDays($kind->days - 1)->toDateString();
        $before = Carbon::parse($from)->subDays($times * $kind->days)->toDateString();
        $rows = Infection::query()->where(['kind_id' => $kind->id, 'wrong' => false])->where('began_on', '>=', $before)->toBase()->pluck('began_on');
        $now = $rows->filter(fn (string $d): bool => $d >= $from)->count();
        $usual = ($rows->count() - $now) / $times;

        return ['now' => $now, 'usual' => round($usual, 1), 'more' => $now >= $kind->least && $now > $this->rules->infection('moreThan') * $usual];
    }

    private function look(InfectionKind $kind, string $today, Centre $centre): void
    {
        $found = $this->compare($kind, $today);

        if (! $found['more'] || InfectionAlarm::query()->where('kind_id', $kind->id)->whereNull('over_at')->exists()) {
            return;
        }

        InfectionAlarm::create(['kind_id' => $kind->id, 'count' => $found['now'], 'usual' => (int) round($found['usual'] * 10)]);

        // Also to whoever wrote it down: that person does not see the sum.
        foreach (StaffMember::query()->where('status', 'active')->get()->filter(fn (StaffMember $m): bool => $m->may(Ability::HandleSafety)) as $lead) {
            $this->messenger->toStaff('care_now', ['centre' => $this->looks->of($centre)->messageName(), 'link' => route('centre.infections')], $lead->phone);
        }
    }
}
