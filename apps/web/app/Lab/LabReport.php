<?php

declare(strict_types=1);

namespace App\Lab;

use App\Access\Ability;
use App\Activity\ActivityLog;
use App\Bills\BillSettings;
use App\Booking\BookingSettings;
use App\Booking\CareLink;
use App\Care\CareBook;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Inbox\OrderSets;
use App\LocalLab\SameTests;
use App\Look\Looks;
use App\Patients\Patient;
use App\Scripts\Prescriber;
use App\Specialists\SpecialistBook;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/** Where each tube is, for the pages of the centre, the care app and the patient. */
final readonly class LabReport
{
    public function __construct(private LabRules $rules, private ActivityLog $log, private SpecialistBook $book) {}

    /** For the menu: refused, lost or late. */
    public function waiting(): int
    {
        return LabSample::query()->where(fn (Builder $q) => $q
            ->where(fn (Builder $q) => $q->whereIn('state', ['refused', 'lost'])->where('settled', false))
            ->orWhere(fn (Builder $q) => $q->whereIn('state', ['wait', 'label'])->where('created_at', '<', now()->subDays($this->rules->waitDays)))
            ->orWhere(fn (Builder $q) => $q->whereIn('state', ['taken', 'sent'])->where('due_at', '<', now()))
            ->orWhere(fn (Builder $q) => $q->where('state', 'sent')->whereIn('bag_id', LabBag::query()->whereNull('here_at')->where('expected_at', '<', now())->select('id'))))->count();
    }

    /** @return array<string, mixed> */
    public function board(Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $open = $this->rows(LabSample::query()->where(fn (Builder $q) => $q->whereIn('state', ['wait', 'label', 'taken', 'sent'])->orWhere(fn (Builder $q) => $q->whereIn('state', ['refused', 'lost'])->where('settled', false)))->oldest()->limit(400), $country);
        $done = $this->rows(LabSample::query()->where('state', 'here')->where('here_at', '>', now()->subDays(7))->latest('here_at')->limit(100), $country);
        $rows = [...$open, ...$done];
        $count = fn (string ...$states): int => count(array_filter($rows, fn (array $r): bool => in_array($r['state'], $states, true)));
        $first = array_key_first(SpecialistBook::months($country)).'-01';
        $since = Carbon::parse($first, $country->timezone)->utc();
        $day = fn (?Carbon $c): string => $c === null ? '' : $c->copy()->setTimezone($country->timezone)->toDateString();
        $taken = LabSample::query()->where('taken_at', '>=', $since)->pluck('taken_at')->map(fn (mixed $t): string => $day(Carbon::parse($t)));
        $bad = LabSample::query()->whereIn('state', ['refused', 'lost'])->where('ended_at', '>=', $since)->get(['id', 'centre_id', 'state', 'refusal', 'ended_at']);

        return [
            'now' => $this->time(now(), $country), 'rows' => $rows, 'bags' => $this->bags($country),
            'numbers' => ['wait' => $count('wait', 'label'), 'moving' => $count('taken', 'sent'), 'late' => count(array_filter($rows, fn (array $r): bool => $r['late'])), 'problems' => count(array_filter($rows, fn (array $r): bool => in_array($r['state'], ['refused', 'lost'], true)))],
            'months' => SpecialistBook::perMonth($taken, $bad->map(fn (LabSample $s): string => $day($s->ended_at)), $country),
            'reasons' => array_values($bad->countBy(fn (LabSample $s): string => $s->state === 'lost' ? 'Not found' : $this->rules->refusals[(string) $s->refusal])->sortDesc()->map(fn (int $n, string $name): array => ['name' => $name, 'value' => $n])->values()->all()),
            'ready' => LabTest::query()->where('active', true)->exists(),
            'may' => ['order' => $me->may(Ability::OrderTests), 'take' => $me->may(Ability::TakeSamples), 'receive' => $me->may(Ability::ReceiveSamples), 'setUp' => $me->may(Ability::SetUpLab)],
        ];
    }

    /** @return list<array<string, mixed>> Bags that are on the way */
    private function bags(Country $country): array
    {
        $bags = LabBag::query()->with('lab')->whereNull('here_at')->oldest('sent_at')->limit(60)->get();
        $all = LabSample::query()->whereIn('bag_id', $bags->modelKeys())->get(['id', 'centre_id', 'bag_id', 'state'])->groupBy('bag_id');

        return array_values($bags->map(function (LabBag $b) use ($country, $all): array {
            $tubes = ($all->get($b->id) ?? collect())->pluck('state');

            return ['id' => $b->id, 'lab' => $b->lab->name, 'own' => $b->lab->own, 'keep' => $b->keep, 'carrier' => $b->carrier, 'sent' => $this->time($b->sent_at, $country), 'expected' => $this->time($b->expected_at, $country), 'tubes' => $tubes->count(), 'left' => $tubes->filter(fn (mixed $s): bool => $s === 'sent')->count(), 'late' => $b->expected_at->isPast()];
        })->all());
    }

    /**
     * @param  Builder<LabSample>  $query
     * @return list<array<string, mixed>>
     */
    public function rows(Builder $query, Country $country): array
    {
        $names = StaffMember::query()->pluck('name', 'id');

        return array_values($query->with(['order', 'lab', 'bag', 'patient' => fn ($q) => $q->withoutGlobalScope('real')])->get()->map(fn (LabSample $s): array => $this->row($s, $country, $names->all()))->all());
    }

    /**
     * @param  array<array-key, mixed>  $names
     * @return array<string, mixed>
     */
    private function row(LabSample $s, Country $country, array $names): array
    {
        // A label that nobody finished is a sample that waits.
        $state = $s->state === 'label' && ! $s->checked_at?->gt(now()->subMinutes($this->rules->labelMinutes)) ? 'wait' : $s->state;

        return [
            'id' => $s->id, 'patientId' => $s->patient->merged_into ?? $s->patient_id, 'patient' => $s->patient->name(), 'file' => $s->patient->file_number, 'tests' => $s->tests, 'tube' => $s->tube, 'keep' => $s->keep,
            'lab' => $s->lab->name, 'labId' => $s->lab_id, 'own' => $s->lab->own, 'state' => $state, 'urgent' => $s->order->urgent, 'code' => in_array($state, ['wait', 'label', 'off'], true) ? '' : (string) $s->code, 'sticker' => $s->sticker,
            'ordered' => $this->time($s->created_at, $country), 'by' => (string) ($names[$s->order->ordered_by] ?? ''), 'taken' => $s->taken_at === null ? null : $this->time($s->taken_at, $country), 'takenBy' => (string) ($names[(string) $s->taken_by] ?? ''),
            'due' => $s->due_at === null ? null : $this->time($s->due_at, $country), 'late' => $s->isLate($this->rules->waitDays), 'problem' => (string) $s->problem, 'bag' => $s->bag_id, 'settled' => $s->settled,
        ];
    }

    /** @return array<string, mixed> Orders of one patient, and what can be ordered */
    public function file(Patient $patient, Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $this->log->centreOnce($me, 'lab.read', ['person' => $patient->name()], $patient->id);
        $files = CareBook::files($patient);
        $rows = collect($this->rows(LabSample::query()->whereIn('patient_id', $files)->latest()->limit(200), $country));
        $orders = LabOrder::query()->whereIn('patient_id', $files)->orderByDesc('number')->limit(100)->get();
        $of = LabSample::query()->whereIn('order_id', $orders->modelKeys())->pluck('order_id', 'id');

        return [
            'patient' => $this->book->who($patient), 'unchecked' => $patient->unchecked, 'may' => ['order' => $me->may(Ability::OrderTests), 'take' => $me->may(Ability::TakeSamples)],
            'orders' => array_values($orders->map(fn (LabOrder $o): array => ['id' => $o->id, 'number' => $o->number, 'at' => $this->time($o->created_at, $country), 'reason' => $o->about['reason'], 'urgent' => $o->urgent, 'samples' => $rows->filter(fn (array $r): bool => $of->get($r['id']) === $o->id)->values()->all()])->all()),
            ...$this->list(false), 'alike' => app(SameTests::class)->names($centre), 'beside' => $me->may(Ability::ReadNotes) ? app(SameTests::class)->beside($patient, $centre) : [], 'quick' => $me->may(Ability::OrderTests) ? app(OrderSets::class)->offer($patient, $centre, $me) : null,
        ];
    }

    /** @return array{labs: list<array<string, mixed>>, tests: list<array<string, mixed>>} */
    public function list(bool $all): array
    {
        $names = StaffMember::query()->pluck('name', 'id');
        $labs = LabPlace::query()->when(! $all, fn ($q) => $q->where('active', true))->orderByDesc('active')->orderBy('name')->get();

        return [
            'labs' => array_values($labs->map($this->lab(...))->all()),
            'tests' => array_values(LabTest::query()->whereIn('lab_id', $labs->modelKeys())->when(! $all, fn ($q) => $q->where('active', true))->orderByDesc('active')->orderBy('name')->get()->map(fn (LabTest $t): array => [...$t->only(['id', 'name', 'tube', 'keep', 'hours', 'prepare', 'alone', 'active', 'careful']), 'result' => $t->parts !== null, 'labId' => $t->lab_id, 'copied' => Carbon::parse($t->copied_on)->format('j M Y').', '.$names->get($t->copied_by)])->all()),
        ];
    }

    /** @return array<string, mixed> */
    private function lab(LabPlace $l): array
    {
        return $l->only(['id', 'name', 'own', 'phone', 'active']);
    }

    /** @return array<string, mixed> Never the birth date before somebody asked for it */
    public function take(Patient $patient, Country $country, StaffMember $me): array
    {
        $files = CareBook::files($patient);
        $open = LabSample::query()->whereIn('patient_id', $files)->where(['state' => 'label', 'checked_by' => $me->id])->where('checked_at', '>', now()->subMinutes($this->rules->labelMinutes))->oldest()->get();

        return [
            'patient' => ['id' => $patient->id, 'name' => $patient->name(), 'file' => $patient->file_number],
            'samples' => $this->rows(LabSample::query()->whereIn('patient_id', $files)->where(fn (Builder $q) => $q->whereIn('state', ['wait', 'label'])->orWhere(fn (Builder $q) => $q->where('state', 'taken')->where('taken_by', $me->id)->where('taken_at', '>', now()->subHour())))->oldest(), $country),
            'open' => array_values($open->map(fn (LabSample $s): array => ['id' => $s->id, 'code' => (string) $s->code, 'until' => $this->time($s->checked_at?->copy()->addMinutes($this->rules->labelMinutes) ?? now(), $country)])->all()),
            'born' => $open->isEmpty() ? null : $patient->birth_date,
        ];
    }

    /** @return array<string, mixed> */
    public function sample(LabSample $sample, Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $row = $this->rows(LabSample::query()->whereKey($sample->id), $country)[0];
        $this->log->centreOnce($me, 'lab.read', ['person' => (string) $row['patient']], (string) $row['patientId']);
        $new = LabSample::query()->where('replaces_id', $sample->id)->value('id');
        $receives = $me->may(Ability::ReceiveSamples);
        $takes = $me->may(Ability::TakeSamples);

        return [
            'sample' => $row, 'lab' => $this->lab($sample->lab), 'way' => $sample->check_way === null ? '' : $this->rules->ways[$sample->check_way], 'reason' => $sample->order->about['reason'], 'order' => $sample->order->number, 'newer' => $new, 'older' => $sample->replaces_id,
            'lines' => array_values(LabLine::query()->where('sample_id', $sample->id)->orderByDesc('id')->get()->map(fn (LabLine $l): array => ['id' => $l->id, 'words' => $l->words, 'by' => $l->actor, 'at' => $this->time($l->created_at, $country)])->all()),
            'may' => ['answer' => $sample->lab->own ? $receives : $takes || $receives, 'take' => $takes, 'order' => $me->may(Ability::OrderTests)],
        ];
    }

    /** @return array<string, mixed> With birth dates: whoever packs or opens a bag compares them with the tubes */
    public function bag(LabBag $bag, Country $country): array
    {
        $rows = $this->rows(LabSample::query()->where('bag_id', $bag->id)->oldest('taken_at')->oldest('id'), $country);
        $born = Patient::query()->withoutGlobalScope('real')->whereKey(array_column($rows, 'patientId'))->pluck('birth_date', 'id');

        return [
            'id' => $bag->id, 'lab' => $this->lab($bag->lab), 'keep' => $bag->keep, 'carrier' => $bag->carrier, 'sent' => $this->time($bag->sent_at, $country), 'expected' => $this->time($bag->expected_at, $country), 'late' => $bag->here_at === null && $bag->expected_at->isPast(),
            'code' => $bag->lab->own ? '' : $bag->code, 'samples' => array_map(fn (array $r): array => [...$r, 'born' => (string) $born->get((string) $r['patientId'])], $rows),
        ];
    }

    /** @return array<string, mixed> What travels with the bag: also who asked and why, because the laboratory needs it */
    public function paper(LabBag $bag, Centre $centre): array
    {
        $country = Country::of($centre->country);
        $samples = LabSample::query()->with('order')->where('bag_id', $bag->id)->get()->keyBy('id');
        $by = fn (string $id): array => Prescriber::of($id)->details ?? ['registration' => '', 'practice' => ''];
        $page = $this->bag($bag, $country);

        return [
            ...$page, 'centre' => ['name' => app(Looks::class)->of($centre)->name(), 'address' => (string) BillSettings::current()->address, 'phone' => (string) BookingSettings::current()->phone],
            'samples' => array_map(function (array $r) use ($samples, $by): array {
                $order = $samples[$r['id']]->order;
                $doctor = $by($order->ordered_by);

                return [...$r, 'reason' => $order->about['reason'], 'order' => $order->number, 'registration' => $doctor['registration'], 'practice' => $doctor['practice']];
            }, $page['samples']),
            'packedBy' => (string) StaffMember::query()->whereKey($bag->packed_by)->value('name'),
        ];
    }

    /** @return array{key: string, title: string, words: string, path: string} */
    public function card(Patient $patient): array
    {
        $states = LabSample::query()->whereIn('patient_id', CareBook::files($patient))->get(['id', 'centre_id', 'state', 'settled']);
        $n = fn (string ...$s): int => $states->filter(fn (LabSample $x): bool => in_array($x->state, $s, true) && ! $x->settled)->count();
        $words = implode(', ', array_filter([$n('refused', 'lost') ? $n('refused', 'lost').' to take again' : '', $n('wait', 'label') ? $n('wait', 'label').' to take' : '', $n('taken', 'sent') ? $n('taken', 'sent').' on the way' : '']));

        return ['key' => 'lab', 'title' => 'Tests', 'words' => $words !== '' ? $words : ($states->isEmpty() ? 'No tests here yet' : 'All samples are at the laboratory'), 'path' => "/centre/tests/patients/{$patient->id}"];
    }

    /** @return list<array<string, mixed>> Orders of the last 60 days that the care team put into the app */
    public function mine(CareLink $link, Patient $patient, Centre $centre, Country $country): array
    {
        $orders = LabOrder::query()->whereIn('patient_id', CareBook::files($patient))->where('in_app', true)->where('created_at', '>', now()->subDays(60))->latest()->limit(20)->get();
        $samples = LabSample::query()->with('lab')->whereIn('order_id', $orders->modelKeys())->whereNotIn('id', LabSample::query()->whereNotNull('replaces_id')->select('replaces_id'))->oldest()->get()->groupBy('order_id');

        return array_values($orders->map(fn (LabOrder $o): array => [
            'id' => $o->id, 'link' => $link->id, 'who' => $link->person->first_name, 'centre' => $centre->name, 'ordered' => $o->created_at->copy()->setTimezone($country->timezone)->toDateString(), 'prepare' => $o->about['prepare'],
            'tests' => array_values(($samples->get($o->id) ?? collect())->map(fn (LabSample $s): array => ['names' => $s->tests, 'state' => $s->state, 'lab' => $s->lab->name])->all()),
        ])->all());
    }

    private function time(Carbon $at, Country $country): string
    {
        return $at->copy()->setTimezone($country->timezone)->format('Y-m-d H:i');
    }
}
