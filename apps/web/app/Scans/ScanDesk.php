<?php

declare(strict_types=1);

namespace App\Scans;

use App\Activity\ActivityLog;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Patients\Patient;
use App\Scripts\ScriptWarnings;
use App\Shelf\Pulls;
use App\Shelf\ShelfItem;
use App\Shelf\ShelfPlace;
use App\Shelf\ShelfStock;
use App\StayMedicines\CheckDesk;
use App\StayMedicines\MedicineOrder;
use App\StayMedicines\MedicinePages;
use App\StayMedicines\MedicineTalk;
use App\StayMedicines\OrderDesk;
use App\StayMedicines\RiskDesk;
use App\StayMedicines\StayMedicine;
use App\Updates\Updates;
use App\Wards\AdmissionDesk;
use App\Wards\AllergyWords;
use App\Wards\ShiftPages;
use App\Wards\Stay;
use App\Wards\StayBand;
use App\Wards\WardGate;
use Illuminate\Support\Collection;

/**
 * A band says who this is. A box is compared with the signed medicines of this person.
 * It never says "right" and never "give it": time and dose, and the yes, belong to a person.
 */
final readonly class ScanDesk
{
    public const string UPDATE = 'ward-scans';

    /** Everything else that comes out is a stop. */
    public const array QUIET = ['patient', 'fits', 'thing', 'no_medicine', 'cupboard', 'test'];

    public function __construct(private AdmissionDesk $taking, private OrderDesk $orders, private WardGate $gate, private ShiftPages $shift, private Updates $updates, private ActivityLog $log) {}

    public function on(Centre $centre): bool
    {
        return $this->taking->on($centre) && $this->updates->has(self::UPDATE, $centre);
    }

    /**
     * @param  ?string  $stay  Whose band was scanned before. Null: nobody yet
     * @param  ?string  $cupboard  Somebody takes from this one
     * @return array{result: string, patient: ?array<string, mixed>, thing: ?array<string, mixed>, lines: list<array<string, mixed>>, cupboard: ?string, stock: ?string}
     */
    public function scan(string $raw, ?string $stay, ?string $cupboard, string $key, Centre $centre, StaffMember $me): array
    {
        $code = Codes::read($raw);
        $out = match ($code->kind) {
            'band' => $this->band($code->code, $stay, $centre, $me), 'cupboard' => $this->cupboard($code->code, $centre, $me), 'label', 'box' => $this->thing($code, $stay, $cupboard, $centre, $me), default => ['result' => $code->kind === 'test' ? 'test' : 'nothing'],
        };
        $full = ['patient' => null, 'thing' => null, 'lines' => [], 'cupboard' => null, 'stock' => null, ...$out];
        $of = $full['patient']['stay'] ?? $stay;
        $patient = $of === null ? null : Stay::query()->whereKey($of)->value('patient_id');

        if (! WardScan::query()->where('key', $key)->exists() && $full['result'] !== 'test') {
            WardScan::create(['key' => $key, 'made_by' => $me->id, 'stay_id' => $patient === null ? null : $of, 'patient_id' => $patient, 'item_id' => $full['thing']['id'] ?? null, 'medicine_id' => $full['lines'][0]['id'] ?? null, 'batch' => mb_substr((string) ($full['thing']['batch'] ?? ''), 0, 40),
                'result' => $full['result'], 'stopped' => ! in_array($full['result'], self::QUIET, true)]);
        }

        return $full;
    }

    /** May this person work with this stay now? */
    public function sees(string $stay, Centre $centre, StaffMember $me): bool
    {
        return Stay::query()->whereKey($stay)->exists() && $this->gate->shut($centre, $me, 'stay', $stay) === null;
    }

    /** @return array{result: string, patient?: array<string, mixed>} */
    private function band(string $code, ?string $now, Centre $centre, StaffMember $me): array
    {
        $band = StayBand::query()->where('code', $code)->first();

        if ($band === null) {
            return ['result' => 'no_band'];
        }

        $stay = Stay::query()->with(['patient' => fn ($q) => $q->withoutGlobalScope('real')])->findOrFail($band->stay_id);

        if (! $this->sees($stay->id, $centre, $me)) {
            // No name: this ward is not theirs now.
            return ['result' => 'other_ward'];
        }

        $who = $this->who($stay, $centre, $me);

        if ($band->ended_at !== null) {
            $this->log->centre($me, 'admission.old_band', ['person' => $stay->patient->name()], patientId: $stay->patient_id);

            return ['result' => 'old_band', 'patient' => $who];
        }

        return ['patient' => $who, 'result' => match (true) {
            ! in_array($stay->state, ['asked', 'in'], true) => 'gone', $now !== null && $now !== $stay->id => 'other_patient', ! $band->known => 'not_known', default => 'patient',
        }];
    }

    /** @return array{result: string, cupboard?: string} */
    private function cupboard(string $code, Centre $centre, StaffMember $me): array
    {
        $label = ScanLabel::query()->where('code', $code)->whereNotNull('place_id')->first();
        $place = $label === null ? null : ShelfPlace::query()->where('off', false)->whereKey((string) $label->place_id)->first();

        return $place === null ? ['result' => 'nothing'] : ($this->gate->shows($centre, $me, $place->ward_id) ? ['result' => 'cupboard', 'cupboard' => $place->id] : ['result' => 'other_ward']);
    }

    /** @return array{result: string, thing?: array<string, mixed>, lines?: list<array<string, mixed>>, stock?: ?string} */
    private function thing(Codes $code, ?string $stay, ?string $cupboard, Centre $centre, StaffMember $me): array
    {
        $label = $code->kind === 'label' ? ScanLabel::query()->whereNotNull('item_id')->where('code', $code->code)->first() : null;
        $item = $code->kind === 'label' ? ShelfItem::query()->find($label?->item_id) : ShelfItem::query()->where('code', $code->code)->orderBy('off')->orderBy('id')->first();

        if ($item === null) {
            return ['result' => 'no_thing'];
        }

        $today = Country::of($centre->country)->today();
        [$batch, $ends] = $label === null ? [$code->batch, $code->endsOn] : [$label->batch, $label->ends_on];
        $lies = $cupboard === null ? new Collection : ShelfStock::query()->where(['place_id' => $cupboard, 'item_id' => $item->id])->where('count', '>', 0)->get()->toBase();

        // The bars say only what it is. When one batch lies here, it is that one, if the person agrees with the box in the hand.
        $stock = $batch === null ? ($lies->count() === 1 ? $lies->first() : null) : $lies->first(fn (ShelfStock $s): bool => mb_strtolower($s->batch) === mb_strtolower($batch));
        $thing = ['id' => $item->id, 'name' => $item->title(), 'unit' => $item->unit, 'medicine' => $item->schedule !== null, 'batch' => $batch, 'ends' => $ends];
        $full = ['thing' => $thing, 'stock' => $stock?->id];

        if (Pulls::isPulled($item, $batch ?? $stock->batch ?? '')) {
            return ['result' => 'pulled', ...$full];
        }

        if (($ends ?? $stock?->ends_on) !== null && ($ends ?? $stock?->ends_on) < $today->toDateString()) {
            return ['result' => 'ended', ...$full];
        }

        if ($stay === null || $item->schedule === null) {
            return ['result' => $item->schedule === null && $stay !== null ? 'no_medicine' : 'thing', ...$full];
        }

        [$result, $lines] = $this->compare($item, $stay, $centre);

        return ['result' => $result, 'lines' => $lines, ...$full];
    }

    /**
     * Words are compared, and the pairs that a pharmacist wrote and a second person signed. No list of medicines comes from us.
     *
     * @return array{string, list<array<string, mixed>>}
     */
    private function compare(ShelfItem $item, string $stay, Centre $centre): array
    {
        $country = Country::of($centre->country);
        $of = Stay::query()->findOrFail($stay);

        if ($of->state !== 'in') {
            return ['gone', []];
        }

        if (! $this->orders->on($centre)) {
            return ['no_list', []];
        }

        $names = [[self::plain($item->name), self::plain($item->strength)], ...ScanName::query()->where('item_id', $item->id)->whereNotNull('signed_at')->whereNull('off_at')->get()->toBase()->map(fn (ScanName $n): array => [self::plain($n->name), self::plain($n->strength)])->all()];
        $now = OrderDesk::now($stay, $country->today());
        $same = $now->filter(fn (StayMedicine $m): bool => in_array(self::plain($m->details['name']), array_column($names, 0), true));
        $fits = $same->filter(fn (StayMedicine $m): bool => in_array([self::plain($m->details['name']), self::plain($m->details['strength'])], $names, true));
        $allergies = ScriptWarnings::words(implode(' ', array_column(AllergyWords::of(new \Illuminate\Database\Eloquent\Collection([$of]), $country)[$stay] ?? [], 'words')));
        $talks = MedicineTalk::query()->whereIn('medicine_id', $same->pluck('id'))->orderBy('created_at')->orderBy('id')->get()->toBase()->groupBy('medicine_id');
        $orders = MedicineOrder::query()->whereIn('id', $same->pluck('order_id'))->get()->keyBy('id');
        $state = fn (StayMedicine $m): string => CheckDesk::state($talks->get($m->id) ?? new Collection);
        $lines = array_values(($fits->isEmpty() ? $same : $fits)->map(fn (StayMedicine $m): array => ['id' => $m->id, ...$m->details, 'state' => $state($m), 'way' => $m->details['way'], 'signed' => MedicinePages::signed($orders->get($m->order_id))['way']])->all());

        return [match (true) {
            array_intersect(ScriptWarnings::words($item->name), $allergies) !== [] || $same->contains(fn (StayMedicine $m): bool => RiskDesk::same($m, $allergies) !== []) => 'allergy',
            $same->isEmpty() => 'none',
            $fits->isEmpty() => 'strength',
            $fits->contains(fn (StayMedicine $m): bool => ! MedicinePages::signed($orders->get($m->order_id))['fits']) => 'unsigned',
            $fits->contains(fn (StayMedicine $m): bool => in_array($state($m), ['ask', 'dose', 'stop'], true)) => 'asked',
            default => 'fits',
        }, $lines];
    }

    /** @return array<string, mixed> */
    private function who(Stay $s, Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $p = Patient::query()->withoutGlobalScope('real')->findOrFail($s->patient_id);
        $this->log->centreOnce($me, 'scan.read', ['person' => $p->name()], $p->id);

        return ['stay' => $s->id, 'name' => $p->name(), 'born' => $p->birth_date, 'number' => $p->file_number, 'place' => $this->shift->here($centre, $me, true)['stays']->first(fn (array $x): bool => $x['stay']->id === $s->id)['place'] ?? null,
            'allergies' => AllergyWords::of(new \Illuminate\Database\Eloquent\Collection([$s]), $country)[$s->id] ?? []];
    }

    /** "10 mg", "10MG" and "10,0" stay what somebody wrote. Only case, blanks and the comma do not count. */
    private static function plain(string $words): string
    {
        return str_replace([' ', ','], ['', '.'], mb_strtolower(trim($words)));
    }
}
