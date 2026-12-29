<?php

declare(strict_types=1);

namespace App\Wards;

use App\Activity\ActivityLog;
use App\Centres\StaffMember;
use App\Lab\LabTest;
use App\Refusal;

/** Sets of orders. The hospital writes them, a doctor who did not write them signs. None comes from us, and no medicine stands in one. */
final readonly class WardSetDesk
{
    /** A dose or a number of tablets. Medicines need a prescription, with its own checks. */
    private const string DOSE = '~\d\s*(mg|mcg|µg|μg|iu|tabs?|tablets?|capsules?|puffs?|drops?)\b~iu';

    public function __construct(private WardRules $rules, private WardBook $book, private ActivityLog $log) {}

    /** @param  list<array{kind: string, words: string, test: ?string, due: string}>  $lines */
    public function save(?string $replaces, string $name, array $lines, StaffMember $me): WardSet
    {
        return $this->book->alone(function () use ($replaces, $name, $lines, $me): WardSet {
            $old = $replaces === null ? null : WardSet::query()->whereNull('off_at')->findOrFail($replaces);
            $old === null && WardSet::query()->whereNull('off_at')->count() >= $this->rules->mostSets && throw new Refusal("At most {$this->rules->mostSets} sets. Take an old one away first.");
            $tests = LabTest::query()->with('lab')->whereKey(array_filter(array_column($lines, 'test')))->get()->keyBy('id');
            $kept = [];

            foreach ($lines as $i => $l) {
                if ($l['kind'] === 'test') {
                    $test = $tests->get((string) $l['test']);
                    $test !== null && $test->active && $test->lab->active || throw new Refusal('One of these tests is not on the list of tests any more.');
                    $test->careful && throw new Refusal("{$test->name} needs a talk with the patient first. Order it on the page of the patient, not from a set.");
                    $l['words'] = $test->name;
                } else {
                    self::noDose($l['words']);
                }

                $kept[] = ['key' => (string) ($i + 1), 'kind' => $l['kind'], 'words' => $l['words'], 'test' => $l['kind'] === 'test' ? $l['test'] : null, 'due' => $l['kind'] === 'task' ? $l['due'] : ''];
            }

            // Two drafts of the same set: the newest one stays.
            $old === null || WardSet::query()->where('replaces_id', $old->id)->whereNull('signed_at')->whereNull('off_at')->update(['off_by' => $me->id, 'off_at' => now()]);
            $set = WardSet::create(['replaces_id' => $old?->id, 'name' => $name, 'lines' => $kept, 'made_by' => $me->id]);
            $this->log->centre($me, 'round.set_written', ['what' => $name]);

            return $set;
        });
    }

    public static function dose(string $words): bool
    {
        return preg_match(self::DOSE, $words) === 1;
    }

    public static function noDose(string $words): void
    {
        self::dose($words) && throw new Refusal('This looks like a medicine with a dose. Medicines need a prescription. Leave it out here.');
    }

    public function sign(string $id, StaffMember $me): WardSet
    {
        return $this->book->alone(function () use ($id, $me): WardSet {
            $set = WardSet::query()->whereNull('off_at')->findOrFail($id);
            $set->signed_at === null || throw new Refusal('This set is signed already.');
            $set->made_by !== $me->id || throw new Refusal('Another doctor has to read and sign what you wrote.');
            $set->update(['signed_by' => $me->id, 'signed_at' => now()]);
            // From now on the new version counts, and the old one is not offered any more.
            $set->replaces_id === null || WardSet::query()->whereKey($set->replaces_id)->whereNull('off_at')->update(['off_by' => $me->id, 'off_at' => now()]);
            $this->log->centre($me, 'round.set_signed', ['what' => $set->name]);

            return $set;
        });
    }

    public function off(string $id, StaffMember $me): void
    {
        $this->book->alone(function () use ($id, $me): void {
            $set = WardSet::query()->whereNull('off_at')->findOrFail($id);
            $set->update(['off_by' => $me->id, 'off_at' => now()]);
            $this->log->centre($me, 'round.set_off', ['what' => $set->name]);
        });
    }
}
