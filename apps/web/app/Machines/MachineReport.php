<?php

declare(strict_types=1);

namespace App\Machines;

use App\Access\Ability;
use App\Buying\BuyDesk;
use App\Buying\BuyReport;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Delivery\SetupJob;
use App\Service\Loan;
use App\Service\ServiceDesk;
use App\Service\ServiceJob;
use App\Service\ServiceReport;
use App\Shop\Vendor;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** The machines of a centre, for the website and the care app. */
final readonly class MachineReport
{
    private const int SOON = 30;

    public function __construct(private ServiceReport $service, private ServiceDesk $desk, private MachineBook $book, private MachineRules $rules, private BuyDesk $buying, private BuyReport $basket) {}

    /** What waits for this person: machines that nobody may use, days that are over, prices, papers to sign. */
    public function waiting(Centre $centre, StaffMember $me): int
    {
        if (! $me->may(Ability::KeepMachines)) {
            return 0;
        }

        $today = Country::of($centre->country)->today()->toDateString();
        $open = ServiceJob::ofCentre($centre->id)->whereIn('stage', ['priced', 'done'])->where(fn ($q) => $q->where('stage', 'priced')->orWhere('proof', 'wait'))->count();

        return $open + Loan::query()->where('for_centre_id', $centre->id)->where(fn ($q) => $q->where('stage', 'offered')->orWhere(fn ($o) => $o->where('stage', 'out')->where('out_proof', 'wait'))->orWhere(fn ($b) => $b->where('stage', 'back')->where('back_proof', 'wait')))->count()
            + CentreMachine::query()->where('stage', 'use')->where(fn ($q) => $q->where('service_on', '<', $today)->orWhere('check_on', '<', $today))->count();
    }

    /** @return array<string, mixed> */
    public function board(Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $today = $country->today();
        $all = CentreMachine::query()->where('stage', '<>', 'gone')->orderBy('name')->orderBy('id')->limit(1000)->get();
        $jobs = ServiceJob::ofCentre($centre->id)->with('vendor')->whereNotIn('stage', ServiceJob::ENDED)->get()->keyBy('machine_id');
        $unsigned = ServiceJob::ofCentre($centre->id)->where(['stage' => 'done', 'proof' => 'wait'])->pluck('machine_id')->all();
        $rows = $all->map(fn (CentreMachine $m): array => [...$this->row($m, $today), 'job' => ($j = $jobs->get($m->id)) === null ? null : ['id' => $j->id, 'number' => $j->number, 'stage' => $j->stage, 'day' => $j->day, 'vendor' => $j->vendor->name], 'sign' => in_array($m->id, $unsigned, true)]);
        $months = array_map(fn (int $n): Carbon => $today->copy()->startOfMonth()->addMonths($n), range(0, 11));
        $days = $all->flatMap(fn (CentreMachine $m): array => array_filter([$m->service_on, $m->check_on]));

        return [
            'numbers' => ['all' => $all->count(), 'out' => $all->whereIn('stage', ['out', 'away'])->count(), 'late' => $rows->where('due', 'late')->count(), 'soon' => $rows->where('due', 'soon')->count()],
            'machines' => array_values($rows->sortBy(fn (array $r): string => match (true) {
                $r['stage'] === 'out' => '0', $r['due'] === 'late' => '1', $r['sign'] || in_array($r['job']['stage'] ?? '', ['priced', 'unsafe'], true) => '2', $r['due'] === 'soon' => '3', default => '4',
            }.mb_strtolower($r['name']))->all()),
            // What is late counts for this month, because it has to be done now.
            'months' => ['labels' => array_map(fn (Carbon $m): string => $m->format('M'), $months), 'values' => array_map(fn (Carbon $m, int $n): int => $days->filter(fn (string $d): bool => str_starts_with($d, $m->format('Y-m')) || ($n === 0 && $d < $m->toDateString()))->count(), $months, array_keys($months))],
            'found' => $this->certificates($centre)->count(), 'may' => ['keep' => $me->may(Ability::KeepMachines)],
        ];
    }

    /** @return array<string, mixed> */
    public function file(CentreMachine $m, Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $jobs = ServiceJob::ofCentre($centre->id)->with(['vendor', 'technician', 'loans.machine', 'loans.crew'])->where('machine_id', $m->id)->latest('number')->limit(30)->get();
        $vendor = $m->vendor_id === null ? null : Vendor::query()->find($m->vendor_id);
        $keep = $me->may(Ability::KeepMachines);
        $setup = $m->setup_job_id === null ? null : SetupJob::query()->find($m->setup_job_id);
        $loan = $m->loan_id === null ? null : Loan::query()->with(['machine', 'crew', 'job'])->find($m->loan_id);

        return [
            ...$this->row($m, $country->today()), 'got' => $m->got_on, 'warranty' => $m->warranty_until, 'inWarranty' => $m->warranty_until !== null && $m->warranty_until >= $country->today()->toDateString(), 'serviceMonths' => $m->service_months, 'checkMonths' => $m->check_months, 'data' => $m->keeps_data, 'helper' => $m->helper,
            'vendor' => $vendor === null ? null : ['id' => $vendor->id, 'name' => $vendor->name, 'phone' => $vendor->phone, 'helps' => $this->desk->helps($vendor)], 'whyNotUse' => $m->stage === 'out' ? $this->book->whyNotUse($m) : null,
            'setup' => $setup === null ? null : ['id' => $setup->id, 'order' => $setup->order_id, 'number' => $setup->number],
            'jobs' => array_values($jobs->map(fn (ServiceJob $j): array => [...$this->service->job($j, 'centre'), 'mayYes' => $j->stage === 'priced' && $this->buying->mayApprove($me, (int) $j->price_cents)])->all()),
            'loan' => $loan === null ? null : [...$this->service->loan($loan, 'centre', $country), 'for' => $loan->job->machine_id],
            'lines' => array_values(MachineLine::query()->where('machine_id', $m->id)->latest('id')->limit(100)->get()->map(fn (MachineLine $l): array => ['id' => $l->id, 'kind' => $l->kind, 'words' => $l->words, 'by' => $l->actor, 'at' => $l->created_at->copy()->setTimezone($country->timezone)->format('j M Y, H:i')])->all()),
            'door' => $this->basket->delivery($me), 'may' => ['keep' => $keep && $m->stage !== 'gone', 'buy' => $me->may(Ability::ApproveBuying)],
        ];
    }

    /** @return list<array{id: string, name: string}> Vendors that this centre bought from, or that help here */
    public function helpers(): array
    {
        return array_values(Vendor::query()->where('stage', 'active')->orderBy('name')->limit(500)->get()->filter($this->desk->helps(...))->map(fn (Vendor $v): array => ['id' => $v->id, 'name' => $v->name])->all());
    }

    /** @return Collection<int, SetupJob> Set up by a technician before this list was there */
    public function certificates(Centre $centre): Collection
    {
        $known = CentreMachine::query()->whereNotNull('setup_job_id')->pluck('setup_job_id');

        return SetupJob::query()->where('stage', 'done')->whereHas('order', fn ($q) => $q->where('for_centre_id', $centre->id))->whereNotIn('id', $known)->orderBy('number')->limit(200)->get()->toBase();
    }

    /** @return array{id: string, name: string, serial: string, place: string, stage: string, next: ?string, service: ?string, check: ?string, due: ?string, days: ?int, why: ?string, whyWords: ?string, since: ?string, radiation: bool, lent: bool} */
    public function row(CentreMachine $m, Carbon $today): array
    {
        $next = $m->nextOn();
        $days = $next === null ? null : (int) Carbon::parse($today->toDateString())->diffInDays(Carbon::parse($next), false);

        return [
            'id' => $m->id, 'name' => $m->name, 'serial' => $m->serial, 'place' => $m->place, 'stage' => $m->stage, 'next' => $next, 'service' => $m->service_on, 'check' => $m->check_on, 'due' => $days === null ? null : ($days < 0 ? 'late' : ($days <= self::SOON ? 'soon' : 'fine')), 'days' => $days,
            'why' => $m->out_why === null ? null : $this->rules->title('outWhys', $m->out_why), 'whyWords' => $m->out_words, 'since' => $m->stage === 'use' ? null : $m->out_at?->copy()->setTimezone('Africa/Johannesburg')->format('j M, H:i'), 'radiation' => $m->radiation, 'lent' => $m->loan_id !== null,
        ];
    }
}
