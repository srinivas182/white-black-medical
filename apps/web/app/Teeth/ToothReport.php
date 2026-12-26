<?php

declare(strict_types=1);

namespace App\Teeth;

use App\Access\Ability;
use App\Booking\BookingSettings;
use App\Booking\CareLink;
use App\Care\CareBook;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Patients\Patient;
use App\Prices\Payer;
use App\Prices\PriceList;
use App\Prices\Service;
use App\Specialists\SpecialistBook;
use App\Specialists\SpecialistRules;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;

/** Pages of the dentist, and the plan that the patient sees. */
final readonly class ToothReport
{
    public function __construct(private SpecialistRules $rules, private SpecialistBook $book, private ToothBook $teeth) {}

    /** For the menu: patients who said yes, with work open and no visit booked. */
    public function waiting(Centre $centre): int
    {
        $people = DentalPlan::query()->where('state', 'yes')->whereHas('items', fn ($q) => $q->where('state', 'open'))->distinct()->pluck('patient_id');

        return $people->count() - count($this->book->booked(array_values(array_map(strval(...), $people->all())), Country::of($centre->country)));
    }

    /** @return array<string, mixed> */
    public function board(Centre $centre): array
    {
        $country = Country::of($centre->country);
        $today = $country->today()->toDateString();
        $plans = DentalPlan::query()->with(['patient' => fn ($q) => $q->withoutGlobalScope('real'), 'items'])->whereIn('state', ['draft', 'offered', 'yes'])->latest()->limit(300)->get();
        $booked = $this->book->booked(array_values(array_map(strval(...), $plans->pluck('patient_id')->unique()->all())), $country);
        $rows = [];
        $open = 0;

        foreach ($plans as $p) {
            $left = $p->items->where('state', 'open');
            $state = $this->state($p, $today);

            if ($state === 'yes' && $left->isEmpty()) {
                continue;
            }

            $state === 'yes' && $open += (int) $left->sum('price_cents');
            $visit = $booked[$p->patient_id] ?? null;
            $rows[] = [
                'id' => $p->id, 'patientId' => $p->patient->merged_into ?? $p->patient_id, 'patient' => $p->patient->name(), 'number' => $p->patient->file_number, 'phone' => $p->patient->phone, 'what' => $p->about['title'], 'state' => $state === 'yes' && $visit === null ? 'book' : $state,
                'words' => match ($state) {
                    'yes' => $visit === null ? 'Agreed. No visit booked' : 'Agreed. Visit booked', 'offered' => 'Waits for a yes', 'over' => 'The price has ended', default => 'Not shown yet',
                },
                'area' => match (true) {
                    $state === 'yes' && $visit !== null => 'money', $state === 'yes', $state === 'over' => 'support', $state === 'offered' => 'day', default => 'setup',
                },
                'day' => $state === 'yes' ? $visit : $p->until,
            ];
        }

        $order = ['book' => 0, 'over' => 1, 'offered' => 2, 'draft' => 3, 'yes' => 4];
        usort($rows, fn (array $a, array $b): int => $order[$a['state']] <=> $order[$b['state']]);
        $first = array_key_first(SpecialistBook::months($country)).'-01';
        $done = DentalItem::query()->where('state', 'done')->where('done_on', '>=', $first)->limit(5000)->get();
        $agreed = DentalPlan::query()->whereNotNull('answered_at')->where('answered_at', '>=', $first)->whereIn('state', ['yes', 'ended'])->get();
        $count = fn (string $s): int => count(array_filter($rows, fn (array $r): bool => $r['state'] === $s));

        return [
            'rows' => $rows, 'money' => $open,
            'numbers' => ['book' => $count('book'), 'offered' => $count('offered') + $count('over'), 'month' => $done->filter(fn (DentalItem $i): bool => str_starts_with((string) $i->done_on, substr($today, 0, 7)))->count()],
            'months' => SpecialistBook::perMonth($done->map(fn (DentalItem $i): string => (string) $i->done_on), $agreed->map(fn (DentalPlan $p): string => (string) $p->answered_at?->copy()->setTimezone($country->timezone)->toDateString()), $country),
            'kinds' => array_values($done->countBy(fn (DentalItem $i): string => $this->rules->jobs[$i->about['job']]['title'])->sortDesc()->map(fn (int $n, string $name): array => ['name' => $name, 'value' => $n])->values()->all()),
        ];
    }

    /** @return array<string, mixed> */
    public function file(Patient $patient, Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $this->book->read('teeth', $patient, $me);
        $names = StaffMember::query()->get()->keyBy('id');
        $marks = ToothMark::query()->whereIn('patient_id', CareBook::files($patient))->orderByDesc('created_at')->orderByDesc('id')->get();
        $undone = $marks->whereNotNull('undoes_id')->keyBy('undoes_id');
        $list = PriceList::load();
        $today = $country->today()->toDateString();
        $day = fn (Carbon $at): string => $at->copy()->setTimezone($country->timezone)->toDateString();

        return [
            'patient' => $this->book->who($patient), 'teeth' => (object) $this->teeth->now($patient), 'may' => $me->may(Ability::TreatTeeth),
            'marks' => array_values($marks->whereNull('undoes_id')->map(fn (ToothMark $m): array => [
                'id' => $m->id, 'tooth' => $m->about['tooth'], 'title' => $this->rules->finds[$m->about['what']]['title'], 'surfaces' => $m->about['surfaces'], 'words' => $m->about['words'], 'by' => (string) $names->get($m->made_by)?->name, 'day' => $day($m->created_at), 'fromPlan' => $m->item_id !== null,
                'gone' => ($u = $undone->get($m->id)) === null ? null : ['by' => (string) $names->get($u->made_by)?->name, 'day' => $day($u->created_at), 'why' => $u->about['words']],
            ])->all()),
            'plans' => array_values(DentalPlan::query()->with('patient')->whereIn('patient_id', CareBook::files($patient))->latest()->get()->map(fn (DentalPlan $p): array => $this->plan($p, $patient, $country, $names))->all()),
            'services' => array_values(Service::query()->where('offered', true)->orderBy('name')->get()->map(fn (Service $s): array => ['id' => $s->id, 'name' => $s->name, 'price' => $list->on($today, $s->id, Payer::from($patient->payer), $me->id)])->all()),
            'lines' => $this->book->lines('teeth', $patient, $country),
        ];
    }

    /**
     * @param  Collection<int|string, StaffMember>  $names
     * @return array<string, mixed>
     */
    public function plan(DentalPlan $p, Patient $patient, Country $country, Collection $names): array
    {
        $services = Service::query()->pluck('name', 'id');
        $prices = $this->teeth->prices($p, $patient, $country);
        $items = $p->items()->get();
        $answer = $p->answer;

        return [
            'id' => $p->id, 'title' => $p->about['title'], 'other' => $p->about['other'], 'risks' => $p->about['risks'], 'state' => $this->state($p, $country->today()->toDateString()), 'until' => $p->until, 'offered' => $p->offered_on, 'inApp' => $p->in_app,
            'total' => $p->state === 'draft' ? array_sum($prices) : $p->total_cents, 'missingPrices' => count(array_filter($items->all(), fn (DentalItem $i): bool => ($i->price_cents ?? $prices[$i->id]) === null)),
            'answer' => $answer === null || $p->state === 'draft' ? null : [...$answer, 'day' => (string) $p->answered_at?->copy()->setTimezone($country->timezone)->toDateString()],
            'made' => $p->created_at->copy()->setTimezone($country->timezone)->toDateString(), 'by' => (string) $names->get($p->made_by)?->name,
            'items' => array_values($items->map(fn (DentalItem $i): array => [
                'id' => $i->id, 'step' => $i->step, 'tooth' => $i->about['tooth'], 'surfaces' => $i->about['surfaces'], 'job' => $i->about['job'], 'title' => $this->rules->jobs[$i->about['job']]['title'], 'words' => $i->about['words'], 'service' => $services->get((string) $i->service_id), 'serviceId' => $i->service_id,
                'price' => $i->price_cents ?? $prices[$i->id], 'priceNow' => $i->price_cents !== null && $i->state === 'open' && $prices[$i->id] !== $i->price_cents ? $prices[$i->id] : null,
                'state' => $i->state, 'done' => $i->done_on, 'by' => $names->get((string) $i->done_by)?->name, 'why' => (string) $i->why, 'twice' => (bool) ($this->rules->jobs[$i->about['job']]['twice'] ?? false),
            ])->all()),
        ];
    }

    /**
     * What the account of the patient sees. Only plans that the dentist showed there.
     *
     * @return list<array<string, mixed>>
     */
    public function mine(CareLink $link, Patient $patient, Centre $centre, Country $country): array
    {
        $today = $country->today()->toDateString();

        return array_values(DentalPlan::query()->with('items')->whereIn('patient_id', CareBook::files($patient))->where('in_app', true)->whereIn('state', ['offered', 'yes', 'no'])->latest()->get()->map(fn (DentalPlan $p): array => [
            'id' => $p->id, 'link' => $link->id, 'who' => $link->person->first_name, 'centre' => $centre->name, 'phone' => BookingSettings::current()->phone, 'title' => $p->about['title'], 'state' => $state = $this->state($p, $today), 'total' => $p->total_cents, 'until' => $p->until, 'other' => $p->about['other'], 'risks' => $p->about['risks'], 'mayAnswer' => $state === 'offered',
            'items' => array_values($p->items->where('state', '!=', 'dropped')->map(fn (DentalItem $i): array => ['id' => $i->id, 'step' => $i->step, 'what' => $this->rules->jobs[$i->about['job']]['title'].($i->about['tooth'] === null ? '' : ", tooth {$i->about['tooth']}"), 'words' => $i->about['words'], 'price' => (int) $i->price_cents, 'done' => $i->done_on])->all()),
        ])->all());
    }

    private function state(DentalPlan $p, string $today): string
    {
        return $p->state === 'offered' && $p->until < $today ? 'over' : $p->state;
    }
}
