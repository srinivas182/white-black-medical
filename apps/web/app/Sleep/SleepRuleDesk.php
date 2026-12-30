<?php

declare(strict_types=1);

namespace App\Sleep;

use App\Activity\ActivityLog;
use App\Centres\StaffMember;
use App\Refusal;
use App\Wards\WardBook;
use Illuminate\Validation\ValidationException;

/**
 * Questions and score of the hospital. One person writes, another one signs, and without that there is none.
 *
 * @phpstan-import-type Look from SleepRule
 * @phpstan-import-type Wake from SleepRule
 */
final readonly class SleepRuleDesk
{
    public function __construct(private WardBook $book, private ActivityLog $log) {}

    /**
     * @param  'look'|'wake'  $kind
     * @param  Look|Wake  $body
     */
    public function save(string $kind, array $body, StaffMember $me): void
    {
        $this->book->alone(function () use ($kind, $body, $me): void {
            isset($body['parts']) && $this->can($body);
            SleepRule::query()->where('kind', $kind)->whereNull('signed_at')->whereNull('off_at')->update(['off_by' => $me->id, 'off_at' => now()]);
            SleepRule::create(['kind' => $kind, 'body' => $body, 'made_by' => $me->id]);
            $this->log->centre($me, 'sleep.rule_written', ['what' => $this->name($kind)]);
        });
    }

    public function sign(string $id, StaffMember $me): void
    {
        $this->book->alone(function () use ($id, $me): void {
            $rule = SleepRule::query()->whereNull('off_at')->findOrFail($id);
            $rule->signed_at === null || throw new Refusal('This is signed already.');
            $rule->made_by !== $me->id || throw new Refusal('Another doctor has to read and sign what you wrote.');
            SleepRule::now($rule->kind)?->update(['off_by' => $me->id, 'off_at' => now()]);
            $rule->update(['signed_by' => $me->id, 'signed_at' => now()]);
            $this->log->centre($me, 'sleep.rule_signed', ['what' => $this->name($rule->kind)]);
        });
    }

    /**
     * A limit that nobody can reach would keep everybody in recovery.
     *
     * @param  Wake  $wake
     */
    private function can(array $wake): void
    {
        $best = 0;

        foreach ($wake['parts'] as $i => $p) {
            $top = array_reduce($p['options'], fn (int $m, array $o): int => max($m, $o['points']), 0);
            $best += $top;
            $p['least'] !== null && $p['least'] > $top && throw ValidationException::withMessages(["parts.{$i}.least" => 'Nobody can reach this: the highest answer has '.$top.' points.']);
        }

        $wake['enough'] > $best && throw ValidationException::withMessages(['enough' => "Nobody can reach this: all highest answers together are {$best}."]);
    }

    private function name(string $kind): string
    {
        return $kind === 'look' ? 'the questions before an anaesthesia' : 'the recovery score';
    }
}
