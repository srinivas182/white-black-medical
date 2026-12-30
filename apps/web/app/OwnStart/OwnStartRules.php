<?php

declare(strict_types=1);

namespace App\OwnStart;

use App\Activity\ActivityLog;
use App\Identity\HqMember;
use App\Launch\LaunchGate;
use App\Start\Practice;
use App\Updates\Updates;
use Illuminate\Support\Facades\DB;
use stdClass;

/** Closed until the owner of the platform opens it. On the live system the launch door has to be open too. */
final readonly class OwnStartRules
{
    public const string UPDATE = 'own-start';

    /** Only a doctor who works alone. A centre with many people is opened together with us. */
    public const string PACKAGE = 'solo-gp';

    public function __construct(private Updates $updates, private LaunchGate $gate, private ActivityLog $log) {}

    public function isThere(): bool
    {
        return $this->isOut(self::UPDATE);
    }

    private function isOut(string $key): bool
    {
        return $this->updates->out()->has($key) || $this->updates->rows()->get($key)?->state === 'done';
    }

    /** @return array{open: bool, freeDays: int, keepDays: int, perDay: int, by: ?string} */
    public function now(): array
    {
        $r = DB::table('own_start_rules')->orderByDesc('id')->first();

        return $r instanceof stdClass ? ['open' => (bool) $r->open, 'freeDays' => (int) $r->free_days, 'keepDays' => (int) $r->keep_days, 'perDay' => (int) $r->per_day, 'by' => (string) $r->by] : ['open' => false, 'freeDays' => 30, 'keepDays' => 30, 'perDay' => 20, 'by' => null];
    }

    /** @return ?string Why nobody can begin alone now. Null: it is open */
    public function closed(): ?string
    {
        return match (true) {
            ! $this->isThere() || ! $this->now()['open'] => 'Nobody can begin alone now. We call you.',
            ! $this->isOut(Practice::UPDATE) => 'Practice with made-up patients has to be there first. We call you.',
            config()->boolean('platform.launch_gate') && ! $this->gate->isOpen('web') => 'We are not live yet. We call you when we begin.',
            default => null,
        };
    }

    public function set(bool $open, int $freeDays, int $keepDays, int $perDay, HqMember $me): void
    {
        DB::table('own_start_rules')->insert(['open' => $open, 'free_days' => $freeDays, 'keep_days' => $keepDays, 'per_day' => $perDay, 'hq_member_id' => $me->id, 'by' => $me->name, 'created_at' => now()]);
        $this->log->hq($me, $open ? 'own-start.opened' : 'own-start.closed', ['free' => (string) $freeDays, 'day' => (string) $perDay]);
    }
}
