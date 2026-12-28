<?php

declare(strict_types=1);

namespace App\ClaimStart;

use App\Activity\ActivityLog;
use App\Centres\Centre;
use App\Claims\SwitchGate;
use App\Identity\HqMember;
use App\Refusal;
use App\Tenancy\CentreContext;
use Illuminate\Support\Facades\DB;

/** A person of HQ lets each centre begin with real claims. Nothing here opens by itself, and what is on its way is never stopped. */
final readonly class ClaimStarts
{
    public function __construct(private ClaimStartRules $rules, private ClaimWatch $watch, private ClaimNeeds $needs, private CentreContext $context, private ActivityLog $log) {}

    /** May something new go out to a real switch? Our own test switch needs no yes. */
    public static function may(Centre $centre, string $service): bool
    {
        return $service === SwitchGate::TEST || ClaimOpen::now($centre->id)?->open === true;
    }

    /** Looks again, now. */
    public function count(Centre $centre): void
    {
        $found = $this->context->run($centre->id, fn (): array => $this->needs->of($centre));
        DB::table('claim_needs')->upsert([['for_centre_id' => $centre->id, 'service' => $found['service'], 'needs' => json_encode($found['needs'], JSON_THROW_ON_ERROR), 'numbers' => '{}', 'counted_at' => now()]], ['for_centre_id'], ['service', 'needs', 'counted_at']);
    }

    public function open(Centre $centre, string $agreed, string $words, HqMember $by): void
    {
        $this->count($centre);
        DB::transaction(function () use ($centre, $agreed, $words, $by): void {
            DB::select("select pg_advisory_xact_lock(hashtext('claim-opens'))");
            ClaimOpen::now($centre->id)?->open === true && throw new Refusal('This centre is open already.');
            /** @var list<string> $needs */
            $needs = json_decode((string) DB::table('claim_needs')->where('for_centre_id', $centre->id)->value('needs'), true, flags: JSON_THROW_ON_ERROR);

            foreach ($needs as $n) {
                $this->rules->needs[$n]['hard'] && throw new Refusal("{$this->rules->needs[$n]['title']}. {$this->rules->needs[$n]['todo']}");
            }

            $needs !== [] && mb_strlen($words) < 10 && throw new Refusal("{$this->rules->needs[$needs[0]]['title']}. Write why this centre can begin without it.");
            $stops = $this->watch->stops();
            $stops === null || throw new Refusal($stops);
            ClaimOpen::create(['for_centre_id' => $centre->id, 'open' => true, 'agreed' => $agreed, 'words' => $words, 'by' => $by->name]);
            $this->log->hq($by, 'claims.opened', ['centre' => $centre->name]);
        });
    }

    public function stop(Centre $centre, string $why, HqMember $by): void
    {
        DB::transaction(function () use ($centre, $why, $by): void {
            DB::select("select pg_advisory_xact_lock(hashtext('claim-opens'))");
            ClaimOpen::now($centre->id)?->open === true || throw new Refusal('This centre is not open.');
            ClaimOpen::create(['for_centre_id' => $centre->id, 'open' => false, 'words' => $why, 'by' => $by->name]);
            $this->log->hq($by, 'claims.stopped', ['centre' => $centre->name, 'why' => $why]);
        });
    }
}
