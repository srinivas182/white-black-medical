<?php

declare(strict_types=1);

namespace App\Employers;

use App\Access\Ability;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Finance\Months;
use App\Patients\Patient;
use App\Scripts\Prescriber;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Employers in the shape that screens need: for the centre, for the worker, and for the employer. The last one never holds a reason or an illness. */
final readonly class EmployerReport
{
    public function __construct(private EmployerRules $rules, private EmployerDesk $desk, private GroupDesk $groups, private FitDesk $fit) {}

    /** For the number in the menu. */
    public function waiting(Centre $centre, StaffMember $me): int
    {
        return ($me->may(Ability::SignFitness) ? count($this->withoutPaper($centre)) : 0) + ($me->may(Ability::BillEmployers) ? count($this->toInvoice($centre)) : 0);
    }

    public function isUsed(): bool
    {
        return Employer::query()->exists();
    }

    /** @return array<string, mixed> */
    public function board(Centre $centre, StaffMember $me): array
    {
        $today = $this->desk->today($centre);
        $rows = Employer::query()->orderByRaw("state = 'on' desc")->orderBy('name')->limit(200)->get();
        $names = $rows->pluck('name', 'id');
        $bills = $me->may(Ability::BillEmployers);
        $days = EmployerDay::query()->where('state', 'open')->where('day', '>=', $today)->orderBy('day')->orderBy('starts')->limit(20)->get();
        $workers = EmployerWorker::query()->toBase()->where('state', 'on')->selectRaw('employer_id, count(*) as many')->groupBy('employer_id')->pluck('many', 'employer_id');
        $open = EmployerInvoice::query()->whereNull('credit_number')->whereNull('paid_on')->get();

        return [
            'employers' => array_values($rows->map(fn (Employer $e): array => [...$this->front($e, $today), 'workers' => (int) ($workers[$e->id] ?? 0), 'owes' => $bills ? (int) $open->where('employer_id', $e->id)->sum('total_cents') : null])->all()),
            'days' => $this->days($days, $names, $centre), 'noPaper' => $me->may(Ability::SignFitness) || $me->may(Ability::RegisterPatients) ? $this->withoutPaper($centre) : [],
            'noYes' => $me->may(Ability::RegisterPatients) || $me->may(Ability::SignFitness) ? FitPaper::query()->whereNotIn('id', FitYes::query()->whereNull('ended_at')->select('paper_id'))->whereNotIn('id', FitPaper::query()->whereNotNull('replaces_id')->select('replaces_id'))->where('created_at', '>=', now()->subDays($this->rules->number('waitDays')))->count() : null,
            'money' => $bills ? ['open' => (int) $open->sum('total_cents'), 'late' => (int) $open->where('due_on', '<', $today)->sum('total_cents'), 'toInvoice' => $this->toInvoice($centre)] : null,
            'months' => $this->months(null, $centre), 'today' => $today, 'may' => ['keep' => $me->may(Ability::KeepEmployers), 'bill' => $bills],
        ];
    }

    /** @return array<string, mixed> */
    public function one(Employer $e, Centre $centre, StaffMember $me): array
    {
        $today = $this->desk->today($centre);
        $workers = EmployerWorker::query()->where(['employer_id' => $e->id, 'state' => 'on'])->get();

        return [
            ...$this->front($e, $today), 'contact' => $e->contact, 'address' => (string) $e->address, 'vatNumber' => (string) $e->vat_number, 'agreedOn' => $e->agreed_on, 'payDays' => $e->pay_days, 'checks' => $e->checks, 'stopped' => $e->stopped_at === null ? null : ['at' => $this->at($e->stopped_at, $centre), 'why' => (string) $e->stopped_why],
            'people' => array_values(EmployerPerson::query()->where('employer_id', $e->id)->oldest()->get()->map(fn (EmployerPerson $p): array => ['id' => $p->id, 'name' => $p->name, 'phone' => $p->phone, 'state' => $p->state === 'invited' && ! $this->desk->mayEnter($p) ? 'ended' : $p->state])->all()),
            'workers' => array_values($workers->map(fn (EmployerWorker $w): array => [...$this->worker($w), 'filed' => $w->patient_id !== null])->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values()->all()),
            'days' => $this->days(EmployerDay::query()->where('employer_id', $e->id)->where('state', 'open')->orderByDesc('day')->limit(60)->get(), collect([$e->id => $e->name]), $centre),
            'invoices' => $me->may(Ability::BillEmployers) ? $this->bills($e->id, $today) : null, 'toInvoice' => $me->may(Ability::BillEmployers) ? array_values(array_filter($this->toInvoice($centre), fn (array $r): bool => $r['employer'] === $e->id)) : [],
            'today' => $today, 'may' => ['keep' => $me->may(Ability::KeepEmployers), 'bill' => $me->may(Ability::BillEmployers)],
        ];
    }

    /** @return array<string, mixed> One day, at the desk and for the doctor */
    public function day(EmployerDay $d, Centre $centre, StaffMember $me): array
    {
        $employer = Employer::query()->findOrFail($d->employer_id);
        $seats = EmployerSeat::query()->with('worker')->where('day_id', $d->id)->where('state', '<>', 'off')->orderBy('at')->get();
        $patients = Patient::query()->whereKey($seats->pluck('worker.patient_id')->filter()->unique()->all())->get()->keyBy('id');
        $papers = FitPaper::query()->whereIn('worker_id', $seats->pluck('worker_id')->all())->orderBy('number')->get()->keyBy('worker_id');
        $yes = FitYes::query()->whereIn('paper_id', $papers->pluck('id')->all())->whereNull('ended_at')->pluck('paper_id')->all();
        $sees = $me->may(Ability::RegisterPatients) || $me->may(Ability::SignFitness);
        $here = EmployerSeat::query()->where('day_id', $d->id)->where('state', '<>', 'off')->pluck('worker_id')->all();

        return [
            ...$this->days(collect([$d]), collect([$employer->id => $employer->name]), $centre)[0], 'employerId' => $employer->id, 'state' => $d->state, 'on' => $employer->now($this->desk->today($centre)) === 'on',
            'free' => array_values(array_unique($this->groups->free($d))), 'today' => $this->desk->today($centre),
            'seats' => array_values($seats->map(function (EmployerSeat $s) use ($patients, $papers, $yes, $sees): array {
                $paper = $papers->get($s->worker_id);
                $paper = $paper !== null && $paper->seat_id === $s->id ? $paper : null;
                $file = $s->worker->patient_id === null ? null : $patients->get($s->worker->patient_id);

                return ['id' => $s->id, 'at' => $s->at, 'state' => $s->state, 'worker' => $this->worker($s->worker), 'file' => ! $sees || $file === null ? null : ['id' => $file->id, 'name' => $file->name(), 'number' => $file->file_number], 'billed' => $s->invoice_id !== null, 'paper' => $paper === null ? null : ['id' => $paper->id, 'number' => $paper->number, 'yes' => in_array($paper->id, $yes, true)]];
            })->all()),
            'others' => array_values(EmployerWorker::query()->where(['employer_id' => $employer->id, 'state' => 'on'])->whereNotIn('id', $here)->get()->map($this->worker(...))->sortBy('name')->values()->all()),
            'may' => ['desk' => $me->may(Ability::RegisterPatients), 'sign' => $me->may(Ability::SignFitness), 'keep' => $me->may(Ability::KeepEmployers)],
        ];
    }

    /** @return array<string, mixed> One worker: the paper, and every one before */
    public function paperPage(EmployerWorker $w, Centre $centre, StaffMember $me): array
    {
        $employer = Employer::query()->findOrFail($w->employer_id);
        $patient = $w->patient_id === null ? null : Patient::query()->findOrFail($w->patient_id);
        $papers = $patient === null ? [] : array_values(array_filter($this->papersOf($patient->id, $centre), fn (array $p): bool => $p['workerId'] === $w->id));
        $seat = EmployerSeat::query()->with('group')->where('worker_id', $w->id)->where('state', 'came')->latest('marked_at')->first();

        return [
            'worker' => $this->worker($w), 'employer' => ['id' => $employer->id, 'name' => $employer->name, 'on' => $employer->now($this->desk->today($centre)) === 'on'], 'file' => $patient === null ? null : ['id' => $patient->id, 'name' => $patient->name(), 'number' => $patient->file_number, 'born' => $patient->birth_date],
            'papers' => $papers, 'dayId' => $seat?->day_id, 'came' => $seat === null ? null : ['day' => $seat->group->day, 'what' => $seat->group->check_name], 'today' => $this->desk->today($centre), 'registered' => Prescriber::of($me->id) !== null,
            'may' => ['sign' => $me->may(Ability::SignFitness), 'desk' => $me->may(Ability::RegisterPatients)],
        ];
    }

    /** @return list<array<string, mixed>> Papers of one patient, newest first, with who saw them. For the worker, and for the centre */
    public function papersOf(string $patientId, Centre $centre): array
    {
        $papers = FitPaper::query()->where('patient_id', $patientId)->latest('number')->limit(50)->get();
        $yeses = FitYes::query()->whereIn('paper_id', $papers->pluck('id')->all())->latest()->orderByDesc('id')->get()->groupBy('paper_id');
        $looks = FitLook::query()->whereIn('paper_id', $papers->pluck('id')->all())->latest('id')->limit(300)->get()->groupBy('paper_id');
        $replaced = $papers->pluck('replaces_id')->filter()->all();
        $today = $this->desk->today($centre);
        $employers = Employer::query()->whereKey($papers->pluck('employer_id')->unique()->all())->get()->keyBy('id');

        return array_values($papers->map(function (FitPaper $p) use ($yeses, $looks, $replaced, $employers, $centre, $today): array {
            $yes = $yeses->get($p->id)?->first(fn (FitYes $y): bool => $y->ended_at === null);
            $old = in_array($p->id, $replaced, true);

            return [
                ...$this->paper($p, $centre), 'workerId' => $p->worker_id, 'old' => $old, 'open' => ! $old && $employers->get($p->employer_id)?->now($today) === 'on', 'yes' => $yes === null || $old ? null : ['at' => $this->at($yes->created_at, $centre), 'way' => $yes->way], 'before' => $yeses->has($p->id),
                'looks' => array_values(($looks->get($p->id)?->toBase() ?? new Collection)->map(fn (FitLook $l): array => ['id' => $l->id, 'person' => $l->person, 'at' => $this->at($l->created_at, $centre)])->all()),
            ];
        })->all());
    }

    /** @return array<string, mixed> What stands on the paper. Nothing else about health is anywhere here */
    public function paper(FitPaper $p, Centre $centre): array
    {
        return ['id' => $p->id, 'number' => $p->number, 'kind' => $p->kind, 'limits' => (string) $p->limits, 'until' => $p->until, 'at' => $this->at($p->created_at, $centre), ...$p->details];
    }

    /** @return array<string, mixed> The first page of the employer */
    public function home(Employer $e, Centre $centre): array
    {
        $today = $this->desk->today($centre);
        $days = EmployerDay::query()->where('employer_id', $e->id)->where('state', 'open')->where('day', '>=', $today)->orderBy('day')->limit(5)->get();
        $shown = $this->fit->shown($e->id)->count();
        $owed = EmployerInvoice::query()->where('employer_id', $e->id)->whereNull('credit_number')->whereNull('paid_on')->get();

        return ['days' => $this->days($days, collect([$e->id => $e->name]), $centre), 'numbers' => ['workers' => EmployerWorker::query()->where(['employer_id' => $e->id, 'state' => 'on'])->count(), 'papers' => $shown, 'owed' => (int) $owed->sum('total_cents'), 'late' => (int) $owed->where('due_on', '<', $today)->sum('total_cents')], 'months' => $this->months($e->id, $centre), 'until' => $e->until, 'left' => (int) Carbon::parse($today)->diffInDays(Carbon::parse($e->until), false)];
    }

    /** @return array<string, mixed> List and days, for the employer */
    public function book(Employer $e, Centre $centre): array
    {
        $today = $this->desk->today($centre);
        $days = EmployerDay::query()->where('employer_id', $e->id)->where('state', 'open')->where('day', '>=', Carbon::parse($today)->subDays(60)->toDateString())->orderBy('day')->limit(40)->get();
        $seats = EmployerSeat::query()->with('worker')->whereIn('day_id', $days->pluck('id')->all())->where('state', '<>', 'off')->orderBy('at')->get()->groupBy('day_id');
        $front = collect($this->days($days, collect([$e->id => $e->name]), $centre))->keyBy('id');

        return [
            'days' => array_values($days->map(fn (EmployerDay $d): array => [...($front[$d->id] ?? []), 'free' => $d->day < $today ? [] : array_values(array_unique($this->groups->free($d))), 'over' => $d->day < $today, 'seats' => array_values(($seats->get($d->id)?->toBase() ?? new Collection)->map(fn (EmployerSeat $s): array => ['id' => $s->id, 'workerId' => $s->worker_id, 'name' => $s->worker->name, 'at' => $s->at, 'state' => $s->state])->all())])->all()),
            'workers' => array_values(EmployerWorker::query()->where(['employer_id' => $e->id, 'state' => 'on'])->get()->map($this->worker(...))->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values()->all()), 'today' => $today,
        ];
    }

    /** @return array<string, mixed> Papers that a worker said yes to. Whoever has none is not explained: maybe nothing is signed, maybe there was no yes */
    public function papers(Employer $e, EmployerPerson $me, Centre $centre): array
    {
        $papers = $this->fit->shown($e->id)->latest('number')->limit(500)->get();
        $this->fit->looked(array_values($papers->map(fn (FitPaper $p): string => $p->id)->all()), $me, $centre);
        $workers = EmployerWorker::query()->where('employer_id', $e->id)->get()->keyBy('id');
        $has = $papers->pluck('worker_id')->all();

        return [
            'rows' => array_values($papers->map(fn (FitPaper $p): array => [...$this->paper($p, $centre), 'staffNumber' => (string) $workers->get($p->worker_id)?->staff_number])->all()),
            'without' => array_values($workers->where('state', 'on')->reject(fn (EmployerWorker $w): bool => in_array($w->id, $has, true))->map(fn (EmployerWorker $w): string => $w->name)->sort()->values()->all()), 'today' => $this->desk->today($centre),
        ];
    }

    /** @return list<array<string, mixed>> */
    public function bills(string $employerId, string $today): array
    {
        return array_values(EmployerInvoice::query()->where('employer_id', $employerId)->latest('number')->limit(60)->get()->map(fn (EmployerInvoice $i): array => ['id' => $i->id, 'number' => $i->number, 'title' => Months::title($i->month), 'day' => $i->day, 'due' => $i->due_on, 'total' => $i->total_cents, 'people' => array_sum(array_column($i->lines, 'many')), 'paidOn' => $i->paid_on, 'credit' => $i->credit_number, 'state' => match (true) {
            $i->credit_number !== null => 'back', $i->paid_on !== null => 'paid', $i->due_on < $today => 'late', default => 'open'
        }])->all());
    }

    /** @return array<string, mixed> */
    public function invoice(EmployerInvoice $i): array
    {
        return ['id' => $i->id, 'number' => $i->number, 'title' => Months::title($i->month), 'day' => $i->day, 'due' => $i->due_on, 'lines' => $i->lines, 'total' => $i->total_cents, 'vat' => $i->vat_cents, 'details' => $i->details, 'paidOn' => $i->paid_on, 'credit' => $i->credit_number === null ? null : ['number' => $i->credit_number, 'day' => (string) $i->credit_day, 'why' => (string) $i->credit_why], 'employerId' => $i->employer_id];
    }

    /** @return array{billed: int, vat: int, open: int} For Finance: these do not stand in the sums of patients */
    public function finance(string $month): array
    {
        $bills = EmployerInvoice::query()->where('month', '<=', $month)->whereNull('credit_number')->get();
        $here = $bills->filter(fn (EmployerInvoice $i): bool => substr($i->day, 0, 7) === substr($month, 0, 7));

        return ['billed' => (int) $here->sum('total_cents'), 'vat' => (int) $here->sum('vat_cents'), 'open' => (int) $bills->whereNull('paid_on')->sum('total_cents')];
    }

    /** @return list<array{worker: string, name: string, employer: string, day: string, dayId: string, filed: bool}> Came, and no doctor has signed yet */
    private function withoutPaper(Centre $centre): array
    {
        $from = Carbon::parse($this->desk->today($centre))->subDays($this->rules->number('waitDays'))->toDateString();
        $seats = EmployerSeat::query()->with(['worker', 'group'])->where('state', 'came')->whereIn('day_id', EmployerDay::query()->where('day', '>=', $from)->select('id'))->whereNotIn('id', FitPaper::query()->whereNotNull('seat_id')->select('seat_id'))->orderBy('marked_at')->limit(300)->get();
        $names = Employer::query()->whereKey($seats->pluck('group.employer_id')->unique()->all())->pluck('name', 'id');

        return array_values($seats->map(fn (EmployerSeat $s): array => ['worker' => $s->worker_id, 'name' => $s->worker->name, 'employer' => (string) $names->get($s->group->employer_id), 'day' => $s->group->day, 'dayId' => $s->day_id, 'filed' => $s->worker->patient_id !== null])->all());
    }

    /** @return list<array{employer: string, name: string, month: string, title: string, people: int, cents: int}> Months that are over */
    private function toInvoice(Centre $centre): array
    {
        $first = Months::of($this->desk->today($centre));
        $done = EmployerInvoice::query()->whereNull('credit_number')->get(['id', 'centre_id', 'employer_id', 'month'])->map(fn (EmployerInvoice $i): string => "{$i->employer_id}|{$i->month}")->all();
        $names = Employer::query()->pluck('name', 'id');
        $month = Carbon::parse($first)->subMonthNoOverflow()->toDateString();
        $seats = EmployerSeat::query()->with('group')->where('state', 'came')->whereNull('invoice_id')->whereIn('day_id', EmployerDay::query()->where('day', '<', $first)->select('id'))->get();
        $found = [];

        // What came too late for an invoice goes on the next one, so the last month that is over takes everything.
        foreach ($seats->groupBy(fn (EmployerSeat $s): string => $s->group->employer_id) as $id => $group) {
            if (! in_array("{$id}|{$month}", $done, true)) {
                $found[] = ['employer' => (string) $id, 'name' => (string) $names->get($id), 'month' => $month, 'title' => Months::title($month), 'people' => $group->count(), 'cents' => (int) $group->sum(fn (EmployerSeat $s): int => $s->group->cents)];
            }
        }

        return $found;
    }

    /** @return array{labels: list<string>, came: list<int>, missed: list<int>} Six months */
    private function months(?string $employerId, Centre $centre): array
    {
        $first = Months::of($this->desk->today($centre));
        $months = array_map(fn (int $i): string => Carbon::parse($first)->subMonthsNoOverflow(5 - $i)->toDateString(), range(0, 5));
        $rows = EmployerSeat::query()->toBase()->join('employer_days as d', 'd.id', '=', 'employer_seats.day_id')->where('d.day', '>=', $months[0])->whereIn('employer_seats.state', ['came', 'missed'])->when($employerId !== null, fn ($q) => $q->where('d.employer_id', $employerId))
            ->selectRaw("to_char(d.day, 'YYYY-MM-01') as month, employer_seats.state, count(*) as many")->groupBy('month', 'employer_seats.state')->get();
        $of = fn (string $state): array => array_map(fn (string $m): int => (int) ($rows->where('month', $m)->firstWhere('state', $state)->many ?? 0), $months);

        return ['labels' => array_map(fn (string $m): string => Carbon::parse($m)->format('M'), $months), 'came' => $of('came'), 'missed' => $of('missed')];
    }

    /**
     * @param  Collection<int, EmployerDay>  $days
     * @param  Collection<array-key, mixed>  $names
     * @return list<array<string, mixed>>
     */
    private function days(Collection $days, Collection $names, Centre $centre): array
    {
        $counts = EmployerSeat::query()->toBase()->whereIn('day_id', $days->pluck('id')->all())->where('state', '<>', 'off')->selectRaw('day_id, state, count(*) as many')->groupBy('day_id', 'state')->get();

        return array_values($days->map(function (EmployerDay $d) use ($names, $counts): array {
            $of = fn (string $s): int => (int) ($counts->where('day_id', $d->id)->firstWhere('state', $s)->many ?? 0);

            return ['id' => $d->id, 'employer' => (string) $names->get($d->employer_id), 'day' => $d->day, 'starts' => $d->starts, 'ends' => $d->ends, 'what' => $d->check_name, 'place' => $d->place, 'address' => (string) $d->address, 'room' => count($d->times()) * $d->at_once, 'booked' => $of('booked'), 'came' => $of('came'), 'missed' => $of('missed')];
        })->all());
    }

    /** @return array{id: string, name: string, number: string, job: string, phone: bool} */
    private function worker(EmployerWorker $w): array
    {
        return ['id' => $w->id, 'name' => $w->name, 'number' => (string) $w->staff_number, 'job' => $w->job, 'phone' => $w->phone !== null];
    }

    /** @return array<string, mixed> */
    private function front(Employer $e, string $today): array
    {
        return ['id' => $e->id, 'name' => $e->name, 'until' => $e->until, 'left' => (int) Carbon::parse($today)->diffInDays(Carbon::parse($e->until), false), 'state' => $e->now($today)];
    }

    private function at(Carbon $at, Centre $centre): string
    {
        return $at->copy()->setTimezone(Country::of($centre->country)->timezone)->format('Y-m-d H:i');
    }
}
