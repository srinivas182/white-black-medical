<?php

declare(strict_types=1);

namespace App\Inbox;

use App\Access\Ability;
use App\Care\CareBook;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Lab\LabOrder;
use App\Lab\LabRules;
use App\Lab\LabSample;
use App\Lab\LabTest;
use App\Patients\Patient;
use App\Refusal;
use App\Updates\Updates;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Fewer taps in an order. A set only picks tests: who said yes, why, and "ordered already" are asked each time as before.
 * A test with rules of its own is never in a set, so nobody orders an HIV test without thinking of it.
 */
final readonly class OrderSets
{
    public const string UPDATE = 'order-sets';

    public function __construct(private InboxRules $rules, private LabRules $lab, private Updates $updates) {}

    public function on(Centre $centre): bool
    {
        return $this->updates->has(self::UPDATE, $centre);
    }

    /** @return ?array{sets: list<array<string, mixed>>, last: ?array{at: string, tests: list<string>, names: list<string>, partly: bool}, share: bool} Null: the centre does not have it */
    public function offer(Patient $patient, Centre $centre, StaffMember $me): ?array
    {
        if (! $this->on($centre) || ! $me->may(Ability::OrderTests)) {
            return null;
        }

        $tests = LabTest::query()->where('active', true)->where('careful', false)->whereHas('lab', fn ($q) => $q->where('active', true))->pluck('name', 'id');
        $sets = OrderSet::query()->whereNull('gone_at')->where(fn ($q) => $q->whereNull('staff_id')->orWhere('staff_id', $me->id))->orderByRaw('staff_id is null')->orderBy('name')->orderBy('id')->get()
            ->map(function (OrderSet $s) use ($tests, $me): array {
                $here = array_values(array_filter($s->tests, fn (string $id): bool => $tests->has($id)));

                return ['id' => $s->id, 'name' => $s->name, 'tests' => $here, 'names' => array_map(fn (string $id): string => (string) $tests[$id], $here), 'partly' => count($here) < count($s->tests), 'reason' => (string) $s->reason, 'mine' => $s->staff_id === $me->id, 'may' => $this->mayEnd($s, $me)];
            })->filter(fn (array $s): bool => $s['tests'] !== []);

        return ['sets' => array_values($sets->all()), 'last' => $this->last($patient, $tests->all(), Country::of($centre->country)), 'share' => $me->may(Ability::ShowResults)];
    }

    /** @param  list<string>  $tests */
    public function keep(string $name, array $tests, string $reason, bool $all, StaffMember $me): OrderSet
    {
        $all && ! $me->may(Ability::ShowResults) && throw new Refusal('A set for the whole centre is made by a doctor. Keep it for yourself.');
        $found = LabTest::query()->whereKey($tests)->where('active', true)->orderBy('name')->get();
        $found->count() === count(array_unique($tests)) || throw new Refusal('One of these tests is not on the list any more. Look at the list again.');
        $careful = $found->where('careful', true)->pluck('name');
        $careful->isEmpty() || throw new Refusal("{$careful->join(', ')} has rules of its own, so it cannot be in a set. Choose it by hand each time.");
        $found->count() < 2 && throw new Refusal('A set has at least 2 tests.');
        $found->count() > $this->lab->mostTests && throw new Refusal("A set has at most {$this->lab->mostTests} tests.");

        return DB::transaction(function () use ($name, $found, $reason, $all, $me): OrderSet {
            DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', ["sets:{$me->centre_id}"]);
            $here = OrderSet::query()->whereNull('gone_at')->where(fn ($q) => $all ? $q->whereNull('staff_id') : $q->where('staff_id', $me->id))->get();
            $here->contains(fn (OrderSet $s): bool => mb_strtolower($s->name) === mb_strtolower($name)) && throw ValidationException::withMessages(['name' => 'There is a set with this name already.']);
            $here->count() >= $this->rules->mostSets && throw new Refusal("At most {$this->rules->mostSets} sets. Take an old one away first.");

            return OrderSet::create(['name' => $name, 'tests' => array_values($found->modelKeys()), 'reason' => $reason === '' ? null : $reason, 'staff_id' => $all ? null : $me->id, 'made_by' => $me->id]);
        });
    }

    public function away(string $id, StaffMember $me): void
    {
        $set = OrderSet::query()->whereNull('gone_at')->findOrFail($id);
        $this->mayEnd($set, $me) || abort(404);
        $set->update(['gone_at' => now(), 'gone_by' => $me->id]);
    }

    private function mayEnd(OrderSet $set, StaffMember $me): bool
    {
        return $set->staff_id === $me->id || ($set->staff_id === null && $me->may(Ability::ShowResults));
    }

    /**
     * What this patient had the last time, whoever ordered it.
     *
     * @param  array<array-key, string>  $names
     * @return ?array{at: string, tests: list<string>, names: list<string>, partly: bool}
     */
    private function last(Patient $patient, array $names, Country $country): ?array
    {
        $order = LabOrder::query()->whereIn('patient_id', CareBook::files($patient))->where('created_at', '>', now()->subDays($this->rules->lastDays))->orderByDesc('created_at')->orderByDesc('id')->first();

        if ($order === null) {
            return null;
        }

        $all = array_values(array_unique(LabSample::query()->where('order_id', $order->id)->get(['id', 'centre_id', 'test_ids'])->flatMap(fn (LabSample $s): array => $s->test_ids ?? [])->all()));
        $here = array_values(array_filter($all, fn (string $id): bool => isset($names[$id])));

        return $here === [] ? null : ['at' => $order->created_at->copy()->setTimezone($country->timezone)->toDateString(), 'tests' => $here, 'names' => array_map(fn (string $id): string => $names[$id], $here), 'partly' => count($here) < count($all)];
    }
}
