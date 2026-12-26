<?php

declare(strict_types=1);

namespace App\Eyes;

use App\Access\Ability;
use App\Bills\BillSettings;
use App\Booking\CareLink;
use App\Care\CareBook;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Patients\Patient;
use App\Scripts\Prescriber;
use App\Scripts\ScriptDesk;
use App\Specialists\SpecialistBook;

/** Pages of the optometrist, and what the patient sees of the own glasses. */
final readonly class EyeReport
{
    public function __construct(private EyeRules $rules, private SpecialistBook $book, private ScriptDesk $desk) {}

    /** For the menu: orders that are late or wait to be measured. */
    public function waiting(Centre $centre): int
    {
        return GlassesOrder::query()->where(fn ($q) => $q->where('state', 'here')->orWhere(fn ($q) => $q->where('state', 'ordered')->where('due_on', '<', Country::of($centre->country)->today()->toDateString())))->count();
    }

    /** @return array<string, mixed> */
    public function board(Centre $centre): array
    {
        $country = Country::of($centre->country);
        $today = $country->today()->toDateString();
        $orders = GlassesOrder::query()->with(['patient' => fn ($q) => $q->withoutGlobalScope('real')])->whereIn('state', ['ordered', 'here', 'ready'])->orderBy('due_on')->limit(300)->get();
        $rows = array_map(function (GlassesOrder $o) use ($today): array {
            $late = $o->state === 'ordered' && $o->due_on < $today;

            return [
                'id' => $o->id, 'patientId' => $o->patient->merged_into ?? $o->patient_id, 'patient' => $o->patient->name(), 'number' => $o->patient->file_number, 'phone' => $o->patient->phone, 'what' => implode(', ', array_filter([$o->about['frame'], $o->about['from']])), 'state' => $late ? 'late' : $o->state,
                'words' => $late ? 'Late' : $this->rules->eyes['states'][$o->state], 'area' => $late ? 'support' : ['ordered' => 'centres', 'here' => 'day', 'ready' => 'money'][$o->state], 'day' => $o->due_on,
            ];
        }, array_values($orders->all()));
        $rank = ['late' => 0, 'here' => 1, 'ready' => 2, 'ordered' => 3];
        usort($rows, fn (array $a, array $b): int => $rank[$a['state']] <=> $rank[$b['state']]);
        $first = array_key_first(SpecialistBook::months($country)).'-01';
        $tests = EyeTest::query()->whereNull('corrects_id')->where('tested_on', '>=', $first)->pluck('tested_on')->map(strval(...));
        $collected = GlassesOrder::query()->where('state', 'collected')->where('collected_on', '>=', $first)->get(['id', 'centre_id', 'ordered_on', 'collected_on']);
        $count = fn (string $s): int => count(array_filter($rows, fn (array $r): bool => $r['state'] === $s));
        $kinds = GlassesScript::query()->where('day', '>=', $first)->limit(5000)->get()->countBy(fn (GlassesScript $s): string => (string) $this->rules->eyes['lenses'][json_decode($s->document, true)['kind']]);

        return [
            'rows' => $rows, 'numbers' => ['late' => $count('late'), 'here' => $count('here'), 'ready' => $count('ready'), 'month' => $tests->filter(fn (string $d): bool => str_starts_with($d, substr($today, 0, 7)))->count()],
            'months' => SpecialistBook::perMonth($tests, $collected->map(fn (GlassesOrder $o): string => (string) $o->collected_on), $country),
            'kinds' => array_values($kinds->sortDesc()->map(fn (int $n, string $name): array => ['name' => $name, 'value' => $n])->values()->all()),
        ];
    }

    /** @return array<string, mixed> */
    public function file(Patient $patient, Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $today = $country->today()->toDateString();
        $this->book->read('eyes', $patient, $me);
        $files = CareBook::files($patient);
        $names = StaffMember::query()->pluck('name', 'id');
        $tests = EyeTest::query()->whereIn('patient_id', $files)->orderByDesc('tested_on')->orderByDesc('id')->get();
        $newer = $tests->whereNotNull('corrects_id')->keyBy('corrects_id');
        $scripts = GlassesScript::query()->whereIn('patient_id', $files)->orderByDesc('number')->get();
        $mine = Prescriber::of($me->id)?->details;

        return [
            'patient' => $this->book->who($patient), 'may' => $me->may(Ability::TestEyes),
            'tests' => array_values($tests->map(fn (EyeTest $t): array => [
                'id' => $t->id, 'day' => $t->tested_on, 'by' => (string) $names->get($t->made_by), ...$t->body, 'signed' => $scripts->contains(fn (GlassesScript $s): bool => $s->test_id === $t->id && $s->state($today) === 'good'),
                'corrected' => ($n = $newer->get($t->id)) === null ? null : ['why' => (string) $n->why, 'by' => (string) $names->get($n->made_by)],
            ])->all()),
            'scripts' => array_values($scripts->map(fn (GlassesScript $s): array => $this->script($s, $today))->all()),
            'orders' => array_values(GlassesOrder::query()->with('script')->whereIn('patient_id', $files)->latest()->get()->map(fn (GlassesOrder $o): array => ['id' => $o->id, 'scriptId' => $o->script_id, 'script' => $o->script->number, ...$o->about, 'state' => $o->state, 'due' => $o->due_on, 'late' => $o->state === 'ordered' && $o->due_on < $today, 'day' => $o->ordered_on])->all()),
            'lines' => $this->book->lines('eyes', $patient, $country), 'registration' => $mine === null ? null : ['qualification' => $mine['qualification'], 'registration' => $mine['registration']], 'signer' => $this->desk->signer(), 'hasAddress' => BillSettings::current()->address !== null,
        ];
    }

    /** @return array<string, mixed> */
    public function script(GlassesScript $s, string $today): array
    {
        return ['id' => $s->id, 'number' => $s->number, 'paper' => json_decode($s->document, true), 'signed' => $s->signed, 'state' => $s->state($today), 'why' => (string) $s->stopped_because];
    }

    /** @return list<array<string, mixed>> Only the newest good one per person */
    public function mine(CareLink $link, Patient $patient, Centre $centre, Country $country): array
    {
        $today = $country->today()->toDateString();
        $script = GlassesScript::query()->whereIn('patient_id', CareBook::files($patient))->where('in_app', true)->whereNull('stopped_at')->where('ends_on', '>=', $today)->orderByDesc('number')->first();

        if ($script === null) {
            return [];
        }

        $order = GlassesOrder::query()->where('script_id', $script->id)->where('state', '!=', 'cancelled')->latest()->first();

        return [['id' => $script->id, 'who' => $link->person->first_name, 'centre' => $centre->name, 'paper' => json_decode($script->document, true), 'signed' => $script->signed, 'order' => $order === null ? null : ['state' => $order->state, 'due' => $order->due_on]]];
    }
}
