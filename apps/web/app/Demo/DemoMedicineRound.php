<?php

declare(strict_types=1);

namespace App\Demo;

use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\MedicineRound\GiveDesk;
use App\MedicineRound\MedicineGive;
use App\MedicineRound\MedicineRoundRule;
use App\MedicineRound\Slots;
use App\StayMedicines\StayMedicine;
use App\Updates\Update;
use App\Updates\Updates;
use App\Wards\Stay;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Two weeks of giving medicines, a signed rule, and one that waits for a second person. All made up. After DemoStayMedicines with hours around now. */
final readonly class DemoMedicineRound
{
    public function __construct(private Updates $updates, private GiveDesk $desk) {}

    public function fill(Centre $centre, StaffMember $owner): void
    {
        DB::select("select pg_advisory_xact_lock(hashtext('demo:updates'))");
        $row = Update::query()->firstOrNew(['key' => GiveDesk::UPDATE], ['percent' => 0, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
        $row->state === 'done' || $row->fill(['state' => 'running', 'first' => [...$row->first, $centre->id]])->save();
        $this->updates->forget();
        $all = StaffMember::query()->orderBy('id')->get();
        $of = fn (string $name): StaffMember => $all->firstWhere('name', $name) ?? $owner;
        [$pharmacist, $grace, $naledi, $zulu] = [$of('Palesa Radebe'), $of('Sister Grace Moloi'), $of('Sister Naledi Dube'), $of('Dr Themba Zulu')];
        $zanele = $of('Sister Zanele Mokoena');
        $stays = Stay::query()->where('state', 'in')->orderBy('in_at')->orderBy('id')->limit(7)->get();
        $lines = StayMedicine::query()->whereIn('stay_id', $stays->pluck('id'))->orderBy('created_at')->orderBy('id')->get();

        if ($lines->isEmpty()) {
            return;
        }

        $this->desk->rule(['source' => 'Made-up paper of a demo hospital, version 1', 'early' => 60, 'late' => 60, 'missed' => 240, 'schedules' => [], 'words' => ['trialin'], 'key' => (string) str()->uuid()], $pharmacist);
        $zulu->id === $pharmacist->id || $this->desk->sign(MedicineRoundRule::query()->whereNull('signed_at')->whereNull('off_at')->sole()->id, $zulu);

        // The days before, on lines that were stopped since.
        foreach ($lines->whereNotNull('stopped_at')->values() as $i => $m) {
            foreach (range(1, 2 + $i % 4) as $n) {
                $kind = ($i + $n) % 9 === 0 ? 'refused' : (($i + $n) % 11 === 0 ? 'not' : 'given');
                $this->past($m->created_at->copy()->addMinutes(10 * $n), $m, $kind, $n % 2 === 1 ? $grace : $naledi, ['why' => $kind === 'not' ? 'none' : null, 'band' => $i % 7 !== 0, 'box' => $i % 7 !== 0, ...($i % 7 === 0 ? ['reasons' => ['scan' => 'Made-up example: the scanner was empty']] : [])]);
            }
        }

        // This morning: one was given, one was refused.
        $country = Country::of($centre->country);

        foreach ($lines->whereNull('stopped_at') as $m) {
            foreach (Slots::of($m, now()->subHours(10), now()->subHours(4), $country) as $due) {
                $refused = $m->details['name'] === 'Mockamide';
                $this->past($due->copy()->addMinutes(7), $m, $refused ? 'refused' : 'given', $grace, ['due_at' => $due, 'words' => $refused ? 'Says that it makes her dizzy' : null, 'band' => ! $refused, 'box' => ! $refused]);
            }
        }

        $two = $lines->first(fn (StayMedicine $m): bool => $m->details['name'] === 'Trialin' && $m->stopped_at === null);
        $due = $two === null ? null : (Slots::of($two, now()->subHour(), now(), $country)[0] ?? null);
        $two === null || $due === null || $this->desk->write($two->stay_id, ['medicine' => $two->id, 'due' => $due->copy()->setTimezone($country->timezone)->format('Y-m-d\TH:i'), 'kind' => 'given', 'why' => null, 'words' => null, 'amount' => null, 'at' => null, 'reasons' => ['scan' => 'Made-up example: her band has no name yet'], 'band' => null, 'box' => null, 'cupboard' => null, 'stock' => null, 'pieces' => null, 'key' => (string) str()->uuid()], $centre, $zanele);
    }

    /** @param  array<string, mixed>  $more */
    private function past(Carbon $at, StayMedicine $m, string $kind, StaffMember $by, array $more): void
    {
        $before = Carbon::getTestNow();

        try {
            Carbon::setTestNow($at);
            MedicineGive::create(['key' => (string) str()->uuid(), 'made_by' => $by->id, 'stay_id' => $m->stay_id, 'patient_id' => $m->patient_id, 'medicine_id' => $m->id, 'kind' => $kind, 'done_at' => $at, 'done_by' => $by->id, ...$more]);
        } finally {
            Carbon::setTestNow($before);
        }
    }
}
