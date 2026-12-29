<?php

declare(strict_types=1);

namespace App\Demo;

use App\AfterCare\AfterCareDesk;
use App\AfterCare\CareFirst;
use App\Bills\BillDraft;
use App\Bills\BillMaker;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\Country\Country;
use App\FirstHour\Arrival;
use App\FirstHour\ArrivalBook;
use App\Identity\Phone;
use App\Patients\Patient;
use App\Patients\PatientBook;
use App\Patients\PatientDetails;
use App\Prices\Payer;
use App\Prices\PriceList;
use App\Prices\Service;
use App\Prices\ServicePrice;
use App\Updates\Update;
use App\Updates\Updates;
use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** The money after the made-up emergencies of eight weeks. Every person, price and answer is invented. Runs after DemoFirstHour. */
final readonly class DemoAfterCare
{
    public function __construct(private Updates $updates, private Team $team, private AfterCareDesk $desk, private ArrivalBook $arrivals, private BillMaker $bills, private PatientBook $patients) {}

    /** @param  string  $clerk  Phone of a person who works with bills. Empty: made up */
    public function fill(Centre $centre, StaffMember $owner, string $clerk): void
    {
        DB::select("select pg_advisory_xact_lock(hashtext('demo:updates'))");
        $row = Update::query()->firstOrNew(['key' => CareFirst::UPDATE], ['percent' => 0, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
        $row->state === 'done' || $row->fill(['state' => 'running', 'first' => [...$row->first, $centre->id]])->save();
        $this->updates->forget();
        $desk = $this->team->invite($clerk === '' ? Phone::madeUp() : Phone::from($clerk), 'Busisiwe Nkosi', ['billing-and-claims'], $owner);
        $desk->update(['status' => 'active']);
        $country = Country::of($centre->country);
        $staff = StaffMember::query()->get();
        $nurse = $staff->firstWhere('name', 'Sister Lerato Maseko') ?? $owner;
        $services = Service::query()->whereIn('name', ['Doctor visit', 'Wound dressing', 'Injection'])->get()->keyBy('name');

        foreach (ServicePrice::query()->whereIn('service_id', $services->modelKeys())->whereNull('staff_member_id')->get() as $p) {
            ServicePrice::query()->updateOrCreate(['service_id' => $p->service_id, 'payer' => $p->payer, 'staff_member_id' => null, 'starts_on' => now()->subDays(70)->toDateString()], ['amount_cents' => $p->amount_cents]);
        }

        $files = [];

        foreach ([['Anna', 'Fourie', 'female', null], ['Joseph', 'Mabaso', 'male', 'Example Medical Aid'], ['Nomsa', 'Tshabalala', 'female', null], ['Peter', 'Naidoo', 'male', 'Example Medical Aid'], ['Thandeka', 'Cele', 'female', null]] as $i => [$first, $last, $sex, $aid]) {
            $files["{$first} {$last}"] = $this->patients->register(new PatientDetails($first, $last, (1961 + 7 * $i).'-05-1'.$i, $sex, 'none', null, Phone::demo('09'.$i), $aid === null ? 'cash' : 'medical_aid', $aid === null ? null : ['scheme' => $aid, 'plan' => '', 'member' => (string) (61_000_200 + $i), 'dependant' => '00']), [], 45, $owner);
        }

        $all = Arrival::query()->where('state', '<>', 'on')->orderBy('came_at')->get()->values();
        $last = $all->count();

        foreach ($all as $i => $a) {
            $left = $a->ended_at ?? now();
            $rest = $last - $i;
            $file = $files[$a->who['name']];

            // The newest one was handed over inside the house, and nobody has written that it is over.
            if ($rest === 1) {
                $this->arrivals->fileLater($a->id, $file->file_number, $file->birth_date, $nurse);

                continue;
            }

            $a->state === 'over' && $this->at($left->copy()->addHours(3), fn () => $this->desk->calm($a->id, $nurse));

            // Two whom nobody knows.
            if ($rest === 2 || $rest === 9) {
                Arrival::query()->whereKey($a->id)->update(['who' => (new Arrival(['who' => ['name' => '', 'age' => $rest === 2 ? '40' : '70', 'sex' => 'male']]))->getAttributes()['who']]);
                $this->at($left->copy()->addHours(4), fn () => $this->desk->done($a->id, [$services['Doctor visit']->id => 1], true, $nurse));

                continue;
            }

            $this->at($left->copy()->addMinutes(40), fn (): Patient => $this->arrivals->fileLater($a->id, $file->file_number, $file->birth_date, $nurse));

            if ($rest === 3) {
                continue;
            }

            $did = [$services['Doctor visit']->id => 1, ...($i % 2 ? [$services['Wound dressing']->id => 1] : []), ...($i % 3 ? [$services['Injection']->id => 1 + $i % 2] : [])];
            $this->at($left->copy()->addHours(4), fn () => $this->desk->done($a->id, $did, $i % 7 !== 6, $nurse));

            if ($rest === 4) {
                continue;
            }

            $day = $left->copy()->addDays(1 + $i % 3);
            $aid = $file->medical_aid !== null;
            $payer = $i % 9 === 4 ? 'road' : ($i % 9 === 7 ? 'work' : ($aid ? 'aid' : 'self'));

            if ($i % 8 === 5) {
                $this->at($day, fn () => $this->desk->askOff($a->id, 'The family cannot pay, and we agreed on it', $desk));
                $rest < 9 || $this->at($day->copy()->addDay(), fn () => $this->desk->sayOff($a->id, true, $owner));

                continue;
            }

            $this->at($day, fn () => $this->desk->payer($a->id, $payer, $desk));

            if ($rest === 5) {
                continue;
            }

            if (in_array($payer, ['road', 'work'], true)) {
                $this->at($day->copy()->addDays(2), fn () => $this->desk->given($a->id, now()->toDateString(), 'EX-'.(400 + $i), $centre, $desk));
                $i < 10 && $payer === 'work' ? $this->at($day->copy()->addDays(20), fn () => $this->desk->answered($a->id, true, 'Made-up example: paid by bank transfer', $desk))
                    : $this->at($day->copy()->addDays(3), fn () => $this->desk->watch($a->id, now()->addDays($i < 20 ? 18 : 60)->toDateString(), 'Call and ask how far it is', $centre, $desk));

                continue;
            }

            $this->at($day, function () use ($a, $file, $did, $aid, $centre, $desk, $services, $country): void {
                $of = $aid ? Payer::MedicalAid : Payer::Cash;
                $list = PriceList::load();
                $names = $services->keyBy('id');
                $total = array_sum(array_map(fn (string $id, int $n): int => $n * (int) $list->on($country->today()->toDateString(), $names[$id]->id, $of), array_keys($did), $did));
                $this->bills->make(new BillDraft($file->id, $of->value, null, array_map(fn (string $id, int $n): array => ['service' => $id, 'quantity' => $n], array_keys($did), array_values($did)), '', '', '', $total, (string) str()->uuid(), after: $a->id), $centre, $desk);
            });
        }
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $work
     * @return T
     */
    private function at(Carbon $when, Closure $work): mixed
    {
        $before = Carbon::getTestNow();

        try {
            Carbon::setTestNow($when->isFuture() ? now() : $when);

            return $work();
        } finally {
            Carbon::setTestNow($before);
        }
    }
}
