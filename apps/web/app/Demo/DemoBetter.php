<?php

declare(strict_types=1);

namespace App\Demo;

use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Claims\Claim;
use App\Claims\ClaimAnswer;
use App\ClaimStart\ClaimTry;
use App\ClaimStart\OwnCheck;
use App\ClaimStart\OwnChecks;
use App\ClaimStart\Tries;
use App\Prices\Service;
use App\Updates\Update;
use App\Updates\Updates;
use Illuminate\Support\Facades\DB;

/** Made-up first tries of the claims that the other demo has sent, and three own checks. */
final readonly class DemoBetter
{
    public function __construct(private Updates $updates) {}

    public function fill(Centre $centre, StaffMember $owner): void
    {
        DB::select("select pg_advisory_xact_lock(hashtext('demo:updates'))");
        $row = Update::query()->firstOrNew(['key' => OwnChecks::UPDATE], ['percent' => 0, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
        $row->state === 'done' || $row->fill(['state' => 'running', 'first' => [...$row->first, $centre->id]])->save();
        $this->updates->forget();
        $answers = ClaimAnswer::query()->orderBy('day')->orderBy('id')->get()->unique('claim_id')->keyBy('claim_id');

        foreach (Claim::query()->with('bill.lines')->whereIn('id', $answers->keys()->all())->whereNotIn('id', ClaimTry::query()->select('claim_id'))->orderBy('day')->orderBy('id')->get() as $claim) {
            /** @var ClaimAnswer $a */
            $a = $answers->get($claim->id);
            $sent = $claim->given['on'] ?? $claim->day;
            ClaimTry::create(['claim_id' => $claim->id, 'number' => 1, 'way' => 'link', 'facts' => Tries::facts($claim, $sent), 'left_at' => "{$sent} 09:00:00+00", 'result' => $a->kind, 'reason' => $a->body['words'] !== '' ? $a->body['words'] : ((string) (collect($a->body['lines'])->first(fn (array $l): bool => $l['words'] !== '')['words'] ?? '') ?: null), 'ended_at' => "{$a->day} 10:00:00+00"]);
        }

        $clerk = StaffMember::query()->where('status', 'active')->get()->first(fn (StaffMember $m): bool => in_array('billing-and-claims', $m->roles, true)) ?? $owner;
        $check = fn (?string $scheme, string $what, ?int $number, string $words, StaffMember $by, ?StaffMember $on): OwnCheck => OwnCheck::create(['scheme' => $scheme, 'what' => $what, 'number' => $number, 'words' => $words, 'made_by' => $by->id, 'state' => $on === null ? 'draft' : 'on', 'on_by' => $on?->id, 'on_at' => $on === null ? null : now(), 'key' => (string) str()->uuid()]);
        $check('Demo Scheme Green', 'always', null, 'DEMO: Look if the service is in the plan', $clerk, $owner);
        $check(null, 'no_referral', null, 'DEMO: Ask for the letter first', $owner, null);
        $check('Demo Scheme Blue', 'amount', (int) (Service::query()->count() > 0 ? 40_000 : 1), 'DEMO: Ask before if the money is enough', $clerk, null);
    }
}
