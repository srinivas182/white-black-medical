<?php

declare(strict_types=1);

namespace App\Protection;

use App\Activity\ActivityLog;
use App\Identity\Account;
use App\Identity\HqMember;
use App\Refusal;
use App\Updates\Updates;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** What the person for compliance and privacy writes down. Nothing can be changed or taken away afterwards. */
final readonly class Protection
{
    public const string UPDATE = 'protection';

    public function __construct(private ProtectionRules $rules, private Updates $updates, private ActivityLog $log) {}

    /** It belongs to HQ and to no centre, so it works as soon as the first centres have it. */
    public function on(): bool
    {
        return $this->updates->out()->has(self::UPDATE) || $this->updates->rows()->get(self::UPDATE)?->state === 'done';
    }

    public function write(string $title, string $words, string $whose, Carbon $found, string $key, HqMember $by): void
    {
        DB::transaction(function () use ($title, $words, $whose, $found, $key, $by): void {
            $breach = Breach::query()->createOrFirst(['key' => $key], ['title' => $title, 'words' => $words, 'whose' => $whose, 'found_at' => $found, 'by' => $by->name]);
            $breach->wasRecentlyCreated && $this->log->hq($by, 'breach.written', ['number' => (string) $breach->refresh()->number]);
        });
    }

    public function step(string $id, string $step, bool $skipped, string $words, HqMember $by): void
    {
        DB::transaction(function () use ($id, $step, $skipped, $words, $by): void {
            $breach = Breach::query()->findOrFail($id);
            in_array($step, array_column($this->rules->steps($breach->whose), 'key'), true) || abort(404);
            $line = BreachStep::query()->createOrFirst(['breach_id' => $id, 'step' => $step], ['skipped' => $skipped, 'words' => $words, 'by' => $by->name]);
            $line->wasRecentlyCreated || throw new Refusal("{$line->by} has done this step already.");
            $this->log->hq($by, $skipped ? 'breach.skipped' : 'breach.step', ['number' => (string) $breach->number, 'step' => $step]);
        });
    }

    public function drill(string $kind, string $day, bool $ok, int $minutes, string $words, string $key, HqMember $by): void
    {
        DB::transaction(function () use ($kind, $day, $ok, $minutes, $words, $key, $by): void {
            $drill = Drill::query()->createOrFirst(['key' => $key], ['kind' => $kind, 'day' => $day, 'ok' => $ok, 'minutes' => $minutes, 'words' => $words, 'by' => $by->name]);
            $drill->wasRecentlyCreated && $this->log->hq($by, 'drill.written', ['kind' => $kind, 'ok' => $ok ? 'yes' : 'no']);
        });
    }

    /** Somebody leaves HQ. All open sessions of this person end too. The lines in the log keep the name. */
    public function endAccess(string $id, string $why, HqMember $by): void
    {
        DB::transaction(function () use ($id, $why, $by): void {
            // Locked together, so two people cannot end each other at the same moment and leave nobody.
            $chiefs = HqMember::query()->where('role', 'hq-super-admin')->orderBy('id')->lockForUpdate()->pluck('id');
            $member = HqMember::query()->lockForUpdate()->findOrFail($id);
            $member->id === $by->id && throw new Refusal('You cannot end your own access. Ask a colleague.');
            $chiefs->contains($by->id) || abort(403);
            $member->update(['ended_at' => now()]);
            $account = Account::query()->findOrFail($member->account_id);
            $account->forceFill(['session_round' => $account->session_round + 1])->save();
            $account->tokens()->delete();
            $this->log->hq($by, 'hq.ended', ['person' => $member->name, 'role' => $member->role, 'why' => $why]);
        });
    }
}
