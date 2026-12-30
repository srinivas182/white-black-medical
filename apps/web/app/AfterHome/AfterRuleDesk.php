<?php

declare(strict_types=1);

namespace App\AfterHome;

use App\Activity\ActivityLog;
use App\Centres\StaffMember;
use App\Refusal;
use App\Wards\WardBook;

/** One person writes when and what the hospital asks, a doctor who did not write it signs. */
final readonly class AfterRuleDesk
{
    public function __construct(private WardBook $book, private ActivityLog $log) {}

    /** @param  array{days: int, tries: int, readDays: int, questions: list<array{key: string, words: string, look: string}>}  $body */
    public function save(array $body, StaffMember $me): void
    {
        $this->book->alone(function () use ($body, $me): void {
            AfterRule::query()->whereNull('signed_at')->whereNull('off_at')->update(['off_by' => $me->id, 'off_at' => now()]);
            AfterRule::create(['body' => $body, 'made_by' => $me->id]);
            $this->log->centre($me, 'after.rule_written', []);
        });
    }

    public function sign(string $id, StaffMember $me): void
    {
        $this->book->alone(function () use ($id, $me): void {
            $rule = AfterRule::query()->whereNull('off_at')->findOrFail($id);
            $rule->signed_at === null || throw new Refusal('This is signed already.');
            $rule->made_by !== $me->id || throw new Refusal('Another doctor has to read and sign what you wrote.');
            AfterRule::now()?->update(['off_by' => $me->id, 'off_at' => now()]);
            $rule->update(['signed_by' => $me->id, 'signed_at' => now()]);
            $this->log->centre($me, 'after.rule_signed', []);
        });
    }
}
