<?php

declare(strict_types=1);

namespace App\Joining;

use App\Activity\ActivityLog;
use App\Agents\Agents;
use App\Ask\Leads;
use App\Centres\Centre;
use App\Centres\OpenCentre;
use App\Country\Country;
use App\Identity\Account;
use App\Identity\HqMember;
use App\Identity\Phone;
use App\Messages\Messenger;
use App\OwnStart\Beginning;
use App\OwnStart\OwnStart;
use App\OwnStart\TryingGate;
use App\Partners\Partners;
use App\Refusal;
use Illuminate\Support\Facades\DB;

/** From "we want to join" to an open centre. */
final readonly class Joining
{
    public function __construct(private OpenCentre $opener, private ActivityLog $log, private Messenger $messenger) {}

    /**
     * One open request per phone number. A second one changes nothing and says nothing,
     * so nobody can find out who has asked before. The answer is for counting only.
     *
     * @param  array{centre_name: string, town: string, package: string, practice_number: ?string, contact_name: string, partner_id: ?string, agent_id?: ?string}  $data
     */
    public function ask(array $data, Phone $phone): bool
    {
        return DB::transaction(function () use ($data, $phone): bool {
            DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', ['join:'.$phone->index()]);

            if (JoinRequest::query()->where('phone_index', $phone->index())->whereIn('stage', JoinRequest::OPEN)->exists()) {
                return false;
            }

            JoinRequest::create([...$data, 'phone' => (string) $phone, 'phone_index' => $phone->index()]);

            return true;
        });
    }

    /** @param  list<string>  $checks */
    public function check(JoinRequest $request, array $checks, HqMember $by): void
    {
        $this->locked($request, function (JoinRequest $r) use ($checks, $by): void {
            $added = array_diff($checks, $r->checks);
            $removed = array_diff($r->checks, $checks);
            $r->update(['checks' => array_values(array_intersect($r->needed(), $checks)), 'stage' => 'checking', 'handled_by' => $by->id]);

            foreach ([['join.checked', $added], ['join.unchecked', $removed]] as [$action, $keys]) {
                foreach ($keys as $key) {
                    $this->log->hq($by, $action, ['request' => $r->id, 'check' => $key]);
                }
            }
        });
    }

    public function approve(JoinRequest $request, string $name, HqMember $by): Centre
    {
        return $this->locked($request, function (JoinRequest $r) use ($name, $by): Centre {
            $r->trying_centre_id !== null && OwnStart::query()->findOrFail($r->trying_centre_id)->sent_at === null && throw new Refusal('This doctor has not typed the numbers yet. There is nothing to look up.');

            if (array_diff($r->needed(), $r->checks) !== []) {
                throw new Refusal('Finish all checks first. Then you can say yes.');
            }

            if (Centre::query()->whereRaw('lower(name) = lower(?)', [$name])->whereNotIn('status', [TryingGate::STATUS, 'retired'])->exists()) {
                throw new Refusal('A centre with this name exists. Add the place, for example the suburb.');
            }

            $centre = $r->trying_centre_id !== null ? app(Beginning::class)->open($r, $name, $by) : $this->opener->open($name, $r->package, Phone::from($r->phone, config()->string('platform.country')), $r->contact_name, $by);
            $r->update(['stage' => 'approved', 'opened_centre_id' => $centre->id, 'handled_by' => $by->id, 'decided_at' => now()]);
            app(Partners::class)->came($r, $centre);
            app(Agents::class)->came($r, $centre);
            app(Leads::class)->opened($r);
            $this->log->hq($by, 'join.approved', ['request' => $r->id, 'centre' => $name]);

            return $centre;
        });
    }

    public function refuse(JoinRequest $request, string $reason, HqMember $by): void
    {
        $this->locked($request, function (JoinRequest $r) use ($reason, $by): void {
            $r->update(['stage' => 'refused', 'reason' => $reason, 'handled_by' => $by->id, 'decided_at' => now()]);
            $this->messenger->fromHq('join_refused', ['name' => $r->contact_name, 'centre' => $r->centre_name, 'link' => route('sign-in')], $r->phone, "join:{$r->id}");
            $this->log->hq($by, 'join.refused', ['request' => $r->id]);
        });
    }

    /**
     * What somebody sees after sign-in, with a phone number that is proven by a code.
     *
     * @return list<array{number: int, centre: string, stage: string, reason: ?string, begin: string, asked: string}>
     */
    public function of(Account $account): array
    {
        return array_values(JoinRequest::query()->where('phone_index', $account->phone_index)->where('stage', '<>', 'approved')->latest()->limit(3)->get()
            ->map(fn (JoinRequest $r): array => ['number' => $r->number, 'centre' => $r->centre_name, 'stage' => $r->stage, 'reason' => $r->reason, 'begin' => app(Beginning::class)->offer($r), 'asked' => $r->created_at->setTimezone(Country::zone())->format('j M Y')])->all());
    }

    /**
     * Two people at HQ who answer at the same time wait for each other.
     *
     * @template T
     *
     * @param  callable(JoinRequest): T  $work
     * @return T
     */
    private function locked(JoinRequest $request, callable $work): mixed
    {
        return DB::transaction(function () use ($request, $work): mixed {
            $fresh = JoinRequest::query()->lockForUpdate()->findOrFail($request->id);

            return $fresh->isOpen() ? $work($fresh) : throw new Refusal('Somebody has answered this request already.');
        });
    }
}
