<?php

declare(strict_types=1);

namespace App\Service;

use App\Buying\OrderReturn;
use App\Country\Country;
use App\Delivery\CrewMember;
use App\Delivery\DeliveryRules;
use App\Delivery\SetupJob;
use App\Safety\NoticeDesk;
use App\Shop\Branch;
use App\Shop\VendorMember;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Work after the sale, as each side sees it. What each side may read is decided here. */
final readonly class ServiceReport
{
    private const int WEEKS = 8;

    public function __construct(private DeliveryRules $checks, private ServiceDesk $desk) {}

    /** @return array<string, mixed> */
    public function job(ServiceJob $j, string $side): array
    {
        $country = Country::of($j->vendor->country);
        $today = $country->today()->toDateString();
        $open = in_array($j->stage, ['planned'], true);

        return [
            'id' => $j->id, 'number' => $j->number, 'kind' => $j->kind, 'machine' => $j->machine_id, 'product' => $j->product, 'serial' => $j->serial ?? $j->sent_serial, 'stage' => $j->stage, 'asked' => $j->asked_words, 'at' => $this->time($j->created_at, $country), 'vendor' => $j->vendor->name, 'phone' => $j->vendor->phone, 'centre' => $j->centre_name,
            'late' => $j->stage === 'asked' && $j->answer_by->isPast(), 'answerBy' => $this->time($j->answer_by, $country), 'warranty' => $j->warranty_until, 'inWarranty' => $j->warranty_until !== null && $j->warranty_until >= $j->created_at->toDateString(), 'again' => $this->desk->wasRepaired($j),
            'price' => $j->price_cents, 'vat' => $j->vat_cents, 'priceWords' => $j->price_words, 'priceUntil' => $j->price_until, 'ended' => $j->price_until !== null && $j->price_until < $today, 'reason' => $j->reason, 'radiation' => $j->radiation, 'data' => $j->keeps_data, 'erased' => $j->erased, 'away' => $j->away_at !== null,
            'day' => $j->day, 'who' => $side === 'centre' ? $j->technician?->firstName() : $j->technician?->name, 'words' => $j->words, 'next' => $j->next_on, 'signed' => $j->isSigned(), 'photo' => $j->photo, 'code' => $side === 'centre' && $open ? $j->code : null,
            // The vendor needs the door to make a price, and no longer when it said no.
            ...($side === 'vendor' ? ['door' => in_array($j->stage, ['refused', 'cancelled'], true) ? null : $j->door, 'branch' => $j->branch_id, 'branchName' => $j->branch?->name, 'technician' => $j->technician_id, 'problem' => $j->problem] : []),
            'loan' => ($loan = $j->loans->first(fn (Loan $l): bool => ! in_array($l->stage, ['no', 'cancelled'], true))) === null ? null : $this->loan($loan, $side, $country),
        ];
    }

    /** @return array<string, mixed> */
    public function loan(Loan $l, string $side, Country $country): array
    {
        $today = $country->today()->toDateString();
        $door = fn (string $way): ?array => $l->getAttribute("{$way}_at") === null ? null : [
            'at' => $this->time($l->getAttribute("{$way}_at"), $country), 'state' => $l->getAttribute("{$way}_state"), 'words' => $l->getAttribute("{$way}_words"), 'by' => $side === 'centre' ? explode(' ', (string) $l->getAttribute("{$way}_by"))[0] : $l->getAttribute("{$way}_by"), 'signer' => $l->getAttribute("{$way}_signer"), 'proof' => $l->getAttribute("{$way}_proof"),
        ];

        return [
            'id' => $l->id, 'number' => $l->number, 'name' => $l->machine->name, 'serial' => $l->machine->serial, 'stage' => $l->stage, 'value' => $l->value_cents, 'terms' => $l->terms, 'due' => $l->due_on, 'late' => $l->stage === 'out' && $l->due_on < $today, 'day' => $l->day, 'who' => $side === 'centre' ? $l->crew?->firstName() : $l->crew?->name, 'crew' => $side === 'vendor' ? $l->crew_id : null,
            'code' => $side === 'centre' && $l->day !== null ? $l->code : null, 'data' => $l->machine->keeps_data, 'erased' => $l->erased, 'out' => $door('out'), 'back' => $door('back'), 'branch' => $l->branch_id,
        ];
    }

    /** @return array<string, mixed> The paper for the file of the machine */
    public function paper(ServiceJob $j): array
    {
        abort_unless($j->stage === 'done', 404);
        $country = Country::of($j->vendor->country);

        return [
            'id' => $j->id, 'number' => $j->number, 'order' => null, 'orderId' => null, 'kind' => $j->kind, 'machine' => $j->machine_id, 'product' => $j->product, 'serial' => $j->serial, 'centre' => $j->centre_name, 'address' => $j->door['address'], 'vendor' => $j->vendor->name, 'company' => $j->vendor->company, 'phone' => $j->vendor->phone,
            'checks' => array_map(fn (array $c): array => ['title' => $c['title'], 'answer' => $j->checks[$c['key']] ?? 'not'], $this->checks->checks($j->radiation)), 'reading' => $j->reading, 'words' => $j->words, 'next' => $j->next_on, 'worker' => $j->worker, 'at' => $this->time($j->ended_at, $country),
            'signer' => $j->isSigned() ? $j->signer : null, 'how' => $j->proof, 'signed' => $j->isSigned() ? $this->time($j->signed_at, $country) : null, 'photo' => $j->photo,
        ];
    }

    /** @return array<string, mixed> */
    public function page(VendorMember $me): array
    {
        $v = $me->vendor;
        $country = Country::of($v->country);
        $today = $country->today();
        $jobs = $this->in(ServiceJob::query(), $me)->with(['vendor', 'branch', 'technician', 'loans.machine', 'loans.crew'])->where(fn ($q) => $q->whereNotIn('stage', ServiceJob::ENDED)->orWhereNotNull('problem')->orWhere('ended_at', '>', now()->subDays(14)))->orderBy('number')->limit(200)->get();
        $loans = $this->in(Loan::query(), $me)->with(['machine', 'crew', 'job'])->whereIn('stage', ['offered', 'agreed', 'out'])->orderBy('due_on')->orderBy('number')->limit(200)->get();
        $own = $this->in(LoanMachine::query(), $me)->with('branch')->where('stage', '<>', 'gone')->orderBy('name')->orderBy('serial')->limit(200)->get();
        $rows = $jobs->map(fn (ServiceJob $j): array => $this->job($j, 'vendor'));
        $weeks = array_map(fn (int $back): Carbon => now($country->timezone)->startOfWeek()->subWeeks($back), range(self::WEEKS - 1, 0));
        $done = $this->in(ServiceJob::query(), $me)->where('stage', 'done')->where('ended_at', '>=', $weeks[0])->get(['id', 'kind', 'ended_at', 'number', 'machine_id', 'vendor_id', 'created_at']);
        $of = fn (Carbon $w, bool $repair): int => $done->filter(fn (ServiceJob $j): bool => ($j->kind === 'repair') === $repair && $j->ended_at !== null && $j->ended_at->betweenIncluded($w, $w->copy()->endOfWeek()))->count();
        $due = $this->due($me, $today->copy()->addDays(60)->toDateString());

        return [
            'numbers' => ['answer' => $jobs->where('stage', 'asked')->count(), 'plan' => $jobs->filter(fn (ServiceJob $j): bool => in_array($j->stage, ['agreed', 'unsafe', 'away'], true) || ($j->stage === 'planned' && $j->technician_id === null))->count(), 'due' => count($due), 'loans' => $loans->where('stage', 'out')->count()],
            'jobs' => array_values($rows->all()), 'due' => $due, 'loans' => array_values($loans->map(fn (Loan $l): array => [...$this->loan($l, 'vendor', $country), 'centre' => $l->job->centre_name, 'job' => $l->service_job_id])->all()),
            'machines' => array_values($own->map(fn (LoanMachine $m): array => ['id' => $m->id, 'name' => $m->name, 'serial' => $m->serial, 'value' => $m->value_cents, 'good' => $m->good_until, 'data' => $m->keeps_data, 'stage' => $m->stage, 'branch' => $m->branch_id, 'branchName' => $m->branch->name])->all()),
            'crew' => $this->crew($me), 'branches' => $this->branches($me), 'today' => $today->toDateString(),
            // One day of one technician, in the order of the addresses, so one part of the town is done at once.
            'days' => array_values($jobs->where('stage', 'planned')->whereNotNull('technician_id')->filter(fn (ServiceJob $j): bool => $j->day !== null && $j->day >= $today->toDateString())->sortBy('day')->groupBy(fn (ServiceJob $j): string => "{$j->day} {$j->technician_id}")->map(fn (Collection $of): array => [
                'day' => (string) $of->first()?->day, 'who' => (string) $of->first()?->technician?->name, 'stops' => array_values($of->sortBy(fn (ServiceJob $j): string => self::town($j->door['address']))->map(fn (ServiceJob $j): array => ['id' => $j->id, 'number' => $j->number, 'product' => $j->product, 'centre' => $j->centre_name, 'address' => $j->door['address'], 'phone' => $j->door['phone'], 'person' => $j->door['person']])->all()),
            ])->take(20)->all()),
            'weeks' => ['labels' => array_map(fn (Carbon $w): string => $w->format('j M'), $weeks), 'repair' => array_map(fn (Carbon $w): int => $of($w, true), $weeks), 'service' => array_map(fn (Carbon $w): int => $of($w, false), $weeks)],
        ];
    }

    /**
     * Machines that this vendor set up or looked after, with a service soon. Newer work on the same number counts.
     *
     * @return list<array{product: string, serial: string, centre: string, address: string, phone: string, person: string, on: string}>
     */
    public function due(VendorMember $me, string $until): array
    {
        $setup = $this->in(SetupJob::query(), $me)->with('order')->where('stage', 'done')->whereNotNull('next_on')->orderBy('ended_at')->limit(5000)->get()->toBase()->map(fn (SetupJob $j): array => ['key' => $j->order->for_centre_id.NoticeDesk::plain($j->serial), 'product' => $j->product, 'serial' => (string) $j->serial, 'centre' => $j->order->centre_name, 'address' => $j->order->delivery['address'], 'phone' => $j->order->delivery['phone'], 'person' => $j->order->delivery['person'], 'on' => (string) $j->next_on, 'ended' => (string) $j->ended_at]);
        $work = $this->in(ServiceJob::query(), $me)->where('stage', 'done')->whereNotNull('next_on')->orderBy('ended_at')->limit(5000)->get()->toBase()->map(fn (ServiceJob $j): array => ['key' => $j->for_centre_id.NoticeDesk::plain($j->serial), 'product' => $j->product, 'serial' => (string) $j->serial, 'centre' => $j->centre_name, 'address' => $j->door['address'], 'phone' => $j->door['phone'], 'person' => $j->door['person'], 'on' => (string) $j->next_on, 'ended' => (string) $j->ended_at]);
        $running = $this->in(ServiceJob::query(), $me)->whereNotIn('stage', ServiceJob::ENDED)->get(['id', 'for_centre_id', 'sent_serial'])->map(fn (ServiceJob $j): string => $j->for_centre_id.NoticeDesk::plain($j->sent_serial))->all();

        return array_values($setup->concat($work)->sortBy('ended')->keyBy('key')->filter(fn (array $r): bool => $r['on'] <= $until && ! in_array($r['key'], $running, true))->sortBy(fn (array $r): string => $r['on'].self::town($r['address']))->take(100)->map(fn (array $r): array => ['product' => $r['product'], 'serial' => $r['serial'], 'centre' => $r['centre'], 'address' => $r['address'], 'phone' => $r['phone'], 'person' => $r['person'], 'on' => $r['on']])->all());
    }

    /** @return array<string, mixed> Goods that come back, for the person whose work that is. No bank account and no other orders. */
    public function back(VendorMember $me): array
    {
        $v = $me->vendor;
        $country = Country::of($v->country);
        $mine = fn (): Builder => OrderReturn::query()->whereHas('order', fn ($q) => $q->where('vendor_id', $v->id));
        $list = $mine()->with(['order.vendor', 'collector'])->where(fn ($q) => $q->whereIn('stage', ['asked', 'agreed', 'referee'])->orWhere(fn ($t) => $t->whereNotNull('taken_at')->whereNull('looked_at'))->orWhere('updated_at', '>', now()->subDays(14)))->oldest()->limit(200)->get();
        $since = now()->subMonths(6);

        return [
            'numbers' => ['answer' => $list->where('stage', 'asked')->count(), 'fetch' => $list->filter(fn (OrderReturn $r): bool => $r->stage === 'agreed' && $r->hasGoods() && $r->taken_at === null)->count(), 'look' => $list->filter(fn (OrderReturn $r): bool => $r->taken_at !== null && $r->looked_at === null)->count(), 'solve' => $list->where('stage', 'agreed')->count()],
            'returns' => array_values($list->map(fn (OrderReturn $r): array => [...$this->goods($r, 'vendor', $country), 'order' => $r->order_id, 'number' => $r->order->number, 'centre' => $r->order->centre_name, 'address' => $r->order->delivery['address']])->all()),
            'crew' => $this->crew($me), 'today' => $country->today()->toDateString(),
            // Why things come back is worth more than who was wrong.
            'whys' => array_values($mine()->where('reason', '<>', 'cancelled')->where('created_at', '>=', $since)->toBase()->selectRaw('reason, count(*) as n')->groupBy('reason')->orderByDesc('n')->orderBy('reason')->get()->map(fn (object $r): array => ['reason' => (string) $r->reason, 'value' => (int) $r->n])->all()),
            'products' => array_values($mine()->where('reason', '<>', 'cancelled')->where('created_at', '>=', $since)->get(['id', 'lines'])->flatMap(fn (OrderReturn $r): array => $r->lines)->groupBy('name')->map(fn (Collection $of, string $name): array => ['name' => $name, 'value' => (int) $of->sum('amount')])->sortByDesc('value')->take(6)->values()->all()),
        ];
    }

    /** @return array<string, mixed> One return with its way back */
    public function goods(OrderReturn $r, string $side, Country $country): array
    {
        return [
            'id' => $r->id, 'reason' => $r->reason, 'words' => $r->words, 'wants' => $r->wants, 'lines' => array_map(fn (array $l): array => ['name' => $l['name'], 'amount' => $l['amount']], $r->lines), 'amount' => $r->amount_cents, 'stage' => $r->stage, 'off' => $r->off, 'how' => $r->how, 'answer' => $r->answer, 'at' => $this->time($r->created_at, $country), 'due' => $r->due_at?->copy()->setTimezone($country->timezone)->toDateString(),
            ...$this->way($r, $side, $country),
        ];
    }

    /** @return array<string, mixed> Who fetches it, in which state it was, and what was found */
    public function way(OrderReturn $r, string $side, Country $country): array
    {
        return ['way' => [
            'goods' => $r->hasGoods(), 'day' => $r->taken_at === null ? $r->day : null, 'who' => $side === 'centre' ? $r->collector?->firstName() : $r->collector?->name, 'code' => $side === 'centre' && $r->taken_at === null && $r->stage === 'agreed' ? $r->code : null, 'crew' => $side === 'vendor' ? $r->collector_id : null,
            'taken' => $this->time($r->taken_at, $country), 'state' => $r->taken_state, 'stateWords' => $r->taken_words, 'proof' => $r->taken_proof, 'photo' => $r->taken_photo && $side !== 'hq', 'looked' => $r->looked, 'lookedAt' => $this->time($r->looked_at, $country), 'lookedWords' => $r->looked_words, 'goesTo' => $side === 'vendor' ? $r->goes_to : null, 'note' => $r->credit_note,
        ]];
    }

    /** @return list<array{id: string, name: string, branch: string, technician: bool}> */
    private function crew(VendorMember $me): array
    {
        return array_values($this->in(CrewMember::query(), $me)->where('status', '<>', 'stopped')->orderBy('created_at')->orderBy('id')->get()->filter(fn (CrewMember $c): bool => $c->mayEnter() && ($c->does(CrewMember::DRIVER) || $c->does(CrewMember::TECHNICIAN)))->map(fn (CrewMember $c): array => ['id' => $c->id, 'name' => $c->name, 'branch' => $c->branch_id, 'technician' => $c->does(CrewMember::TECHNICIAN)])->all());
    }

    /** @return list<array{id: string, name: string}> */
    private function branches(VendorMember $me): array
    {
        return array_values($me->vendor->branches()->where('open', true)->when($me->branch_id, fn ($q, string $id) => $q->whereKey($id))->get()->map(fn (Branch $b): array => ['id' => $b->id, 'name' => $b->name])->all());
    }

    /**
     * A branch sees its own work only.
     *
     * @template M of Model
     *
     * @param  Builder<M>  $all
     * @return Builder<M>
     */
    private function in(Builder $all, VendorMember $me): Builder
    {
        return $all->where('vendor_id', $me->vendor_id)->when($me->branch_id, fn (Builder $q, string $id): Builder => $q->where('branch_id', $id));
    }

    /** The last words of an address are the town. We have no map. */
    private static function town(string $address): string
    {
        $parts = preg_split('/[,\n]/', $address) ?: [];

        return mb_strtolower(implode(' ', array_map(trim(...), array_reverse($parts))));
    }

    private function time(?Carbon $at, Country $country): ?string
    {
        return $at?->copy()->setTimezone($country->timezone)->format('D j M, H:i');
    }
}
