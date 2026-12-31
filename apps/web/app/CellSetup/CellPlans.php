<?php

declare(strict_types=1);

namespace App\CellSetup;

use App\Activity\ActivityLog;
use App\Country\Country;
use App\Identity\HqMember;
use App\Identity\Phone;
use App\Refusal;
use App\Watch\Cell;
use App\Watch\CellTalk;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * A new cell with one button: one person prepares, a second one allows it, and the new server asks with a code for everything it has to know.
 * This page starts no server and spends no money. Somebody with the right to the new server starts the one command there.
 */
final readonly class CellPlans
{
    /** Hours. After that a new code is one tap away. */
    public const int CODE_HOURS = 24;

    public function __construct(private CellTalk $talk, private ActivityLog $log) {}

    /** @param  array{name: string, title: string, address: string, country: string, place: string, test: bool, person: string}  $said */
    public function prepare(array $said, Phone $phone, HqMember $by): CellPlan
    {
        return $this->alone(function () use ($said, $phone, $by): CellPlan {
            ($said['name'] === config()->string('platform.cell') || Cell::query()->whereKey($said['name'])->exists()) && throw new Refusal('A cell with this short name is here already.');
            $same = rtrim($said['address'], '/');
            ($same === rtrim(config()->string('app.url'), '/') || Cell::query()->where('address', $same)->exists() || CellPlan::query()->whereNull('off_at')->where('address', $same)->exists()) && throw new Refusal('Another cell has this address.');
            CellPlan::query()->whereNull('off_at')->where('name', $said['name'])->exists() && throw new Refusal('This cell is prepared already.');
            $country = Country::all()[$said['country']] ?? throw new Refusal('The program does not know this country. It comes with an update, after its points are checked.');
            $country->test && ! $said['test'] && throw new Refusal("{$country->title} is made up. Only a test cell may have it.");
            $plan = CellPlan::create([...$said, 'phone' => (string) $phone, 'made_id' => $by->id, 'made_by' => $by->name]);
            $this->log->hq($by, 'cell.planned', ['cell' => $said['name']]);

            return $plan;
        });
    }

    /** @return string The code. It is shown once */
    public function allow(string $id, HqMember $by): string
    {
        return $this->alone(function () use ($id, $by): string {
            $plan = $this->open($id);
            $plan->yes_at === null || throw new Refusal('Somebody has allowed it already.');
            $plan->made_id === $by->id && throw new Refusal('You prepared it. Somebody else has to allow it.');
            // From now on both sides know each other, with a secret that no person sees.
            $secret = $this->talk->add($plan->name, $plan->title, $plan->address, null, $by);
            $plan->update(['yes_id' => $by->id, 'yes_by' => $by->name, 'yes_at' => now(), 'secret' => $secret]);
            $this->log->hq($by, 'cell.allowed', ['cell' => $plan->name]);

            return $this->newCode($plan);
        });
    }

    /** The code was lost, is too old, or went to a wrong server. The one before is dead at once. */
    public function again(string $id, HqMember $by): string
    {
        return $this->alone(function () use ($id, $by): string {
            $plan = $this->open($id);
            $plan->yes_at === null && throw new Refusal('First somebody else has to allow it.');
            $this->works($plan) && throw new Refusal('This cell works already.');
            $this->log->hq($by, 'cell.code', ['cell' => $plan->name]);

            return $this->newCode($plan);
        });
    }

    public function drop(string $id, string $why, HqMember $by): void
    {
        $this->alone(function () use ($id, $why, $by): void {
            $plan = $this->open($id);
            $this->works($plan) && throw new Refusal('This cell works already. Take it off the list under Cells.');
            $plan->update(['off_at' => now(), 'off_by' => $by->name, 'off_why' => $why, 'secret' => null, 'code_hash' => null]);
            Cell::query()->whereKey($plan->name)->exists() && $this->talk->remove($plan->name, $why, $by);
            $this->log->hq($by, 'cell.dropped', ['cell' => $plan->name, 'why' => $why]);
        });
    }

    /**
     * Asked by the new server. The first one that comes with the code gets it, and only that one can ask again: a stopped setup is started a second time.
     *
     * @return ?array{cell: string, title: string, address: string, country: string, place: string, test: bool, person: string, phone: string, other: string, secret: string}
     */
    public function take(string $code, string $mark): ?array
    {
        return $this->alone(function () use ($code, $mark): ?array {
            $plan = CellPlan::query()->where('code_hash', hash('sha256', $code))->whereNull('off_at')->where('code_until', '>', now())->first();
            $from = hash('sha256', $mark);

            if ($plan === null || $plan->secret === null || $this->works($plan) || ($plan->taken_mark !== null && ! hash_equals($plan->taken_mark, $from))) {
                return null;
            }

            $plan->taken_mark === null && $plan->update(['taken_mark' => $from, 'taken_at' => now()]);

            return ['cell' => $plan->name, 'title' => $plan->title, 'address' => $plan->address, 'country' => $plan->country, 'place' => $plan->place, 'test' => $plan->test, 'person' => $plan->person, 'phone' => $plan->phone,
                'other' => implode('|', [config()->string('platform.cell'), config()->string('platform.cell'), rtrim(config()->string('app.url'), '/')]), 'secret' => $plan->secret];
        });
    }

    /** @return list<array<string, mixed>> */
    public function rows(HqMember $me): array
    {
        // A cell that works needs no plan. Its secret stands in the list of cells from then on.
        CellPlan::query()->whereNull('off_at')->whereNotNull('secret')->get()->filter($this->works(...))->each(fn (CellPlan $p) => $p->update(['secret' => null, 'code_hash' => null]));

        return array_values(CellPlan::query()->whereNull('off_at')->orderByDesc('created_at')->limit(30)->get()->reject(fn (CellPlan $p): bool => $this->works($p))->map(fn (CellPlan $p): array => $this->row($p, $me))->all());
    }

    /** @return ?array<string, mixed> */
    public function of(string $cell, HqMember $me): ?array
    {
        $plan = CellPlan::query()->whereNull('off_at')->where('name', $cell)->first();

        return $plan === null || $this->works($plan) ? null : $this->row($plan, $me);
    }

    /** @return array<string, mixed> */
    private function row(CellPlan $p, HqMember $me): array
    {
        $day = fn (Carbon $at): string => $at->copy()->setTimezone(Country::zone())->format('j M, H:i');

        return ['id' => $p->id, 'name' => $p->name, 'title' => $p->title, 'address' => $p->address, 'country' => (Country::all()[$p->country] ?? null)->title ?? $p->country, 'place' => $p->place, 'test' => $p->test, 'person' => $p->person, 'by' => $p->made_by, 'on' => $day($p->created_at), 'mine' => $p->made_id === $me->id,
            'yes' => $p->yes_at === null ? null : ['by' => (string) $p->yes_by, 'on' => $day($p->yes_at)], 'taken' => $p->taken_at === null ? null : $day($p->taken_at),
            'state' => match (true) {
                $p->yes_at === null => 'asks', $p->taken_at !== null => 'taken', $p->code_until?->isFuture() === true => 'code', default => 'old'
            }, 'until' => $p->code_until === null ? null : $day($p->code_until)];
    }

    private function newCode(CellPlan $plan): string
    {
        $code = bin2hex(random_bytes(20));
        $plan->update(['code_hash' => hash('sha256', $code), 'code_until' => now()->addHours(self::CODE_HOURS), 'taken_mark' => null, 'taken_at' => null]);

        return $code;
    }

    private function open(string $id): CellPlan
    {
        return CellPlan::query()->whereNull('off_at')->lockForUpdate()->findOrFail($id);
    }

    private function works(CellPlan $plan): bool
    {
        return (Cell::query()->find($plan->name)->report['setup'] ?? false) === true;
    }

    /**
     * @template T
     *
     * @param  callable(): T  $work
     * @return T
     */
    private function alone(callable $work): mixed
    {
        return DB::transaction(function () use ($work): mixed {
            DB::select("select pg_advisory_xact_lock(hashtext('cell-plans'))");

            return $work();
        });
    }
}
