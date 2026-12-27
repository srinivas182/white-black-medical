<?php

declare(strict_types=1);

namespace App\Imaging;

use App\Access\Ability;
use App\Care\CareBook;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Files\Table;
use App\Patients\Patient;
use App\Specialists\SpecialistBook;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;

/** The lists of the machines, one order, and the register. */
final readonly class ImageReport
{
    /** Pictures of one month in the register. */
    private const int MOST = 3000;

    public function __construct(private ImageRules $rules, private ImageSetup $setup, private ImageBook $book, private SpecialistBook $people) {}

    public function isUsed(): bool
    {
        return ImageMachine::query()->exists();
    }

    /** For the menu: somebody waits for a doctor, or something urgent has no time yet. */
    public function waiting(): int
    {
        return ImageOrder::query()->where(fn (Builder $q) => $q->where('state', 'stop')->orWhere(fn (Builder $q) => $q->where(['state' => 'wait', 'urgent' => true])))->count();
    }

    /** @return array<string, mixed> */
    public function board(Centre $centre, StaffMember $me, string $day): array
    {
        $country = Country::of($centre->country);
        $today = $country->today()->toDateString();
        $day = preg_match('/^\d{4}-\d{2}-\d{2}$/', $day) === 1 && strtotime($day) !== false ? $day : $today;
        $from = Carbon::parse($day, $country->timezone);
        $planned = ImageOrder::query()->where('starts_at', '>=', $from->copy()->utc())->where('starts_at', '<', $from->copy()->addDay()->utc())->whereNot('state', 'off')->orderBy('starts_at')->limit(400);

        return [
            'day' => $day, 'today' => $today, 'now' => now()->setTimezone($country->timezone)->format('Y-m-d H:i'), 'machines' => $this->machines(), 'exams' => $this->exams(), 'planned' => $this->rows($planned, $country),
            // Started before midnight and not over yet: this part of the day is not free.
            'before' => array_values(ImageOrder::query()->whereNotNull('machine_id')->where('starts_at', '<', $from->copy()->utc())->where('ends_at', '>', $from->copy()->utc())->whereNot('state', 'off')->get()->map(fn (ImageOrder $o): array => ['id' => $o->id, 'machineId' => $o->machine_id, 'at' => "{$day} 00:00", 'minutes' => (int) ceil($from->diffInMinutes($o->ends_at)), 'state' => $o->state])->all()),
            'waiting' => $this->rows(ImageOrder::query()->where('state', 'wait')->orderByDesc('urgent')->oldest()->limit(200), $country), 'stopped' => $this->rows(ImageOrder::query()->where('state', 'stop')->oldest('checked_at')->limit(100), $country),
            'numbers' => $this->numbers($country), 'accepted' => $this->setup->accepted() !== null,
            'may' => ['order' => $me->may(Ability::OrderImages), 'plan' => $me->may(Ability::PlanImages), 'take' => $me->may(Ability::TakeImages), 'decide' => $me->may(Ability::DecideImages), 'setUp' => $me->may(Ability::SetUpImages), 'register' => $me->may(Ability::SeeImageRegister)],
        ];
    }

    /** @return array{pictures: int, repeats: int, labels: list<string>, perMonth: list<int>, again: list<int>, why: list<array{name: string, value: int}>} */
    private function numbers(Country $country): array
    {
        $since = Carbon::parse(array_key_first(SpecialistBook::months($country)).'-01', $country->timezone)->utc();
        $done = ImageOrder::query()->where('state', 'done')->where('done_at', '>=', $since)->get(['id', 'centre_id', 'done_at', 'repeats', 'repeat_why']);
        $day = fn (ImageOrder $o): string => (string) $o->done_at?->copy()->setTimezone($country->timezone)->toDateString();
        $again = $done->filter(fn (ImageOrder $o): bool => $o->repeats > 0);
        $months = SpecialistBook::perMonth($done->map($day)->all(), $again->map($day)->all(), $country);

        return ['pictures' => $done->count(), 'repeats' => $again->count(), 'labels' => $months['labels'], 'perMonth' => $months['a'], 'again' => $months['b'],
            'why' => array_values($again->countBy(fn (ImageOrder $o): string => $this->rules->repeats[(string) $o->repeat_why] ?? 'Something else')->sortDesc()->map(fn (int $n, string $name): array => ['name' => $name, 'value' => $n])->all())];
    }

    /** @return array<string, mixed> */
    public function file(Patient $patient, Centre $centre, StaffMember $me): array
    {
        return [
            'patient' => $this->people->who($patient), 'unchecked' => $patient->unchecked, 'exams' => $this->exams(true), 'may' => ['order' => $me->may(Ability::OrderImages) || $me->may(Ability::PlanImages), 'self' => $me->may(Ability::OrderImages)],
            'orders' => $this->rows(ImageOrder::query()->whereIn('patient_id', CareBook::files($patient))->latest()->limit(100), Country::of($centre->country)),
        ];
    }

    /** @return array<string, mixed> */
    public function one(ImageOrder $order, Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $names = StaffMember::query()->whereKey(array_filter([$order->ordered_by, $order->checked_by, $order->done_by]))->pluck('name', 'id');
        $time = fn (?Carbon $c): ?string => $c === null ? null : $this->time($c, $country);
        $old = $order->checked_at !== null && $order->checked_at->lt(now()->subMinutes($this->rules->checkMinutes));
        $files = ImageFile::query()->where('order_id', $order->id)->whereNull('hidden_at')->oldest()->get();
        // The machine wrote its dose into the file: then nobody has to type it.
        $fromFile = [];

        foreach ($files as $f) {
            foreach ($f->about['dose'] ?? [] as $what => $value) {
                $fromFile[$what] = $what === 'dap' ? round(($fromFile[$what] ?? 0) + $value / ($this->rules->units[$order->machine->dap_unit ?? 'mGy·cm²'] ?? 1), 3) : max($fromFile[$what] ?? 0, $value);
            }
        }

        return [
            ...$this->row($order, $country), 'reason' => $order->about['reason'], 'from' => trim("{$order->about['from']}, {$order->about['fromNumber']}", ', '), 'prepare' => $order->exam->prepare, 'machine' => $order->machine === null ? null : ['name' => $order->machine->name, 'place' => $order->machine->place, 'dapUnit' => $order->machine->dap_unit],
            'asks' => in_array($order->state, ['done', 'off'], true) ? [] : $this->book->questions($order), 'accepted' => $this->setup->accepted() !== null, 'old' => $order->state === 'ready' && $old,
            'answers' => $order->answers, 'checked' => $order->checked_by === null ? null : ['by' => $names[$order->checked_by] ?? '', 'at' => $time($order->checked_at)], 'decision' => $order->decision,
            'done' => $order->state !== 'done' ? null : ['by' => $names[$order->done_by] ?? '', 'at' => $time($order->done_at), 'exposures' => $order->exposures, 'repeats' => $order->repeats, 'why' => $this->rules->repeats[(string) $order->repeat_why] ?? '', 'dose' => $order->dose ?? [], 'words' => $order->done_words],
            'problem' => $order->problem, 'doseFromFile' => $fromFile,
            'files' => array_values($files->map(fn (ImageFile $f): array => ['id' => $f->id, 'kind' => $f->kind, 'shown' => $f->shown, 'size' => $f->bytes, 'at' => $time($f->created_at)])->all()),
            'lines' => array_values(ImageLine::query()->where('order_id', $order->id)->orderByDesc('id')->limit(100)->get()->map(fn (ImageLine $l): array => ['id' => $l->id, 'words' => $l->words, 'by' => $l->actor, 'at' => (string) $time($l->created_at)])->all()),
            'may' => ['plan' => $me->may(Ability::PlanImages), 'take' => ImageSetup::mayUse($me, $order->kind), 'decide' => $me->may(Ability::DecideImages), 'openFile' => $me->may(Ability::SeePatients)],
        ];
    }

    /** @return array<string, mixed> */
    public function setUp(StaffMember $me): array
    {
        $yes = $this->setup->accepted();
        $middles = [];

        foreach (ImageExam::query()->whereNotNull('level')->get() as $e) {
            $all = $this->book->doses($e->id, (string) $this->rules->kinds[$e->kind]['main'], 200);
            $middles[$e->id] = count($all) < $this->rules->middleOf ? null : ImageRules::middle($all);
        }

        return ['machines' => $this->machines(), 'exams' => $this->exams(), 'questions' => $this->rules->questions, 'mark' => $this->setup->mark(), 'middles' => (object) $middles,
            'accepted' => $yes === null ? null : ['by' => (string) StaffMember::query()->whereKey($yes->accepted_by)->value('name'), 'registration' => $yes->registration, 'on' => $yes->created_at->toDateString()], 'mayAccept' => array_intersect($me->roles, ImageSetup::REGISTERED) !== []];
    }

    /** @return array<string, mixed> What an inspector of radiation asks for */
    public function register(Centre $centre, string $month): array
    {
        $country = Country::of($centre->country);
        $month = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month) === 1 ? $month : $country->today()->format('Y-m');
        $rows = $this->registered($country, $month);
        $doses = [];

        foreach (ImageExam::query()->orderBy('name')->get() as $e) {
            $main = $this->rules->kinds[$e->kind]['main'];
            $all = $main === null ? [] : $this->book->doses($e->id, $main, 200);

            if ($all !== []) {
                $doses[] = ['name' => $e->name, 'what' => $main, 'count' => count($all), 'middle' => count($all) < $this->rules->middleOf ? null : ImageRules::middle($all), 'level' => $e->level, 'from' => $e->level_from];
            }
        }

        return ['month' => $month, 'thisMonth' => $country->today()->format('Y-m'), 'rows' => $rows, 'doses' => $doses, 'more' => count($rows) === self::MOST];
    }

    /** @return list<list<string>> */
    public function table(Centre $centre, string $month): array
    {
        $lines = [['Date', 'Surname and name', 'Birth date', 'Gender', 'Why', 'Picture', 'Side', 'Asked by', 'Machine', 'Exposures with repeats', 'Repeats', 'Why again', 'DAP mGy·cm²', 'CTDIvol mGy', 'DLP mGy·cm', 'Gland dose mGy', 'Beam minutes', 'Held by', 'Made by', 'What it showed']];

        foreach ($this->registered(Country::of($centre->country), $month) as $r) {
            $lines[] = [$r['at'], $r['patient'], $r['born'], $r['sex'], $r['reason'], $r['exam'], $r['side'], $r['asked'], $r['machine'], (string) $r['exposures'], (string) $r['repeats'], $r['why'], ...array_map(fn (string $d): string => isset($r['dose'][$d]) ? (string) $r['dose'][$d] : '', ['dap', 'ctdi', 'dlp', 'agd', 'minutes']), $r['holder'], $r['by'], $r['showed']];
        }

        return $lines;
    }

    public function csv(Centre $centre, string $month): Response
    {
        return Table::download($this->table($centre, $month), "x-ray-register-{$month}");
    }

    /** @return list<array<string, mixed>> Only what was made with radiation: ultrasound and magnet do not belong in here */
    private function registered(Country $country, string $month): array
    {
        $from = Carbon::parse("{$month}-01", $country->timezone);
        $kinds = array_keys(array_filter($this->rules->kinds, fn (array $k): bool => $k['radiation']));
        $orders = ImageOrder::query()->with(['patient', 'machine'])->where('state', 'done')->whereIn('kind', $kinds)->where('done_at', '>=', $from->copy()->utc())->where('done_at', '<', $from->copy()->addMonth()->utc())->orderBy('done_at')->limit(self::MOST)->get();
        $names = StaffMember::query()->pluck('name', 'id');
        // The code of practice wants a short word about what the picture showed.
        $showed = PictureReport::query()->whereKey($orders->pluck('report_id')->filter()->all())->get()->mapWithKeys(fn (PictureReport $r): array => [$r->id => str($r->body['conclusion'])->squish()->limit(160)->toString()]);

        return array_values($orders->map(fn (ImageOrder $o): array => [
            'showed' => (string) $showed->get((string) $o->report_id), 'id' => $o->id, 'at' => $o->done_at === null ? '' : $this->time($o->done_at, $country), 'patient' => "{$o->patient->last_name}, {$o->patient->first_name}", 'born' => $o->patient->birth_date, 'sex' => $o->patient->sex, 'reason' => $o->about['reason'], 'exam' => $o->about['exam'], 'side' => $o->side,
            'asked' => $o->about['from'] !== '' ? "{$o->about['from']}, {$o->about['fromNumber']}" : (string) ($names[$o->ordered_by] ?? ''), 'machine' => $o->machine->name ?? '', 'exposures' => $o->exposures ?? 0, 'repeats' => $o->repeats ?? 0, 'why' => $this->rules->repeats[(string) $o->repeat_why] ?? '',
            'dose' => $o->dose ?? [], 'holder' => $o->done_words['holder'] ?? '', 'by' => (string) ($names[$o->done_by] ?? ''),
        ])->all());
    }

    /** @return array{key: string, title: string, words: string, path: string} */
    public function card(Patient $patient): array
    {
        $states = ImageOrder::query()->whereIn('patient_id', CareBook::files($patient))->pluck('state');
        $open = $states->filter(fn (string $s): bool => ! in_array($s, ['done', 'off'], true))->count();
        $done = $states->filter(fn (string $s): bool => $s === 'done')->count();

        return ['key' => 'imaging', 'title' => 'Pictures', 'words' => $states->isEmpty() ? 'No X-ray or scan here yet' : "{$open} to be made, {$done} made", 'path' => "/centre/imaging/patients/{$patient->id}"];
    }

    /** @return list<array<string, mixed>> */
    private function machines(): array
    {
        return array_values(ImageMachine::query()->orderBy('name')->get()->map(fn (ImageMachine $m): array => ['id' => $m->id, 'name' => $m->name, 'kind' => $m->kind, 'place' => $m->place, 'dapUnit' => $m->dap_unit, 'from' => $m->from, 'until' => $m->until, 'licence' => $m->licence, 'licenceUntil' => $m->licence_until, 'active' => $m->active])->all());
    }

    /** @return list<array<string, mixed>> */
    public function exams(bool $only = false): array
    {
        return array_values(ImageExam::query()->when($only, fn (Builder $q) => $q->where('active', true))->orderBy('name')->get()->map(fn (ImageExam $e): array => ['id' => $e->id, 'name' => $e->name, 'kind' => $e->kind, 'minutes' => $e->minutes, 'prepare' => $e->prepare, 'sided' => $e->sided, 'womb' => $e->womb, 'asks' => $e->asks, 'level' => $e->level, 'levelFrom' => $e->level_from, 'active' => $e->active])->all());
    }

    /**
     * @param  Builder<ImageOrder>  $query
     * @return list<array<string, mixed>>
     */
    private function rows(Builder $query, Country $country): array
    {
        return array_values($query->with('patient')->get()->map(fn (ImageOrder $o): array => $this->row($o, $country))->all());
    }

    /** @return array<string, mixed> */
    private function row(ImageOrder $o, Country $country): array
    {
        return [
            'id' => $o->id, 'number' => $o->number, 'patientId' => $o->patient_id, 'patient' => $o->patient->name(), 'age' => (int) Carbon::parse($o->patient->birth_date)->diffInYears(now()), 'exam' => $o->about['exam'], 'kind' => $o->kind, 'side' => $o->side, 'urgent' => $o->urgent, 'state' => $o->state,
            'machineId' => $o->machine_id, 'at' => $o->starts_at === null ? null : $this->time($o->starts_at, $country), 'minutes' => $o->minutes, 'late' => $o->state === 'plan' && $o->starts_at?->lt(now()->subMinutes($this->rules->lateMinutes)), 'by' => $o->about['from'], 'since' => $this->time($o->created_at, $country),
        ];
    }

    private function time(Carbon $at, Country $country): string
    {
        return $at->copy()->setTimezone($country->timezone)->format('Y-m-d H:i');
    }
}
