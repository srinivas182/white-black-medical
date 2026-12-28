<?php

declare(strict_types=1);

namespace App\ClaimStart;

use App\Activity\ActivityLog;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Claims\Claim;
use App\Claims\SwitchGate;
use App\Prices\Service;
use App\Refusal;
use App\Updates\Updates;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Warnings that a centre makes for itself. One person writes one, sees what it would have done to old claims, and another person turns it on.
 *
 * @phpstan-import-type Facts from ClaimTry
 */
final readonly class OwnChecks
{
    public const string UPDATE = 'claims-better';

    public function __construct(private ClaimStartRules $rules, private Updates $updates, private ActivityLog $log) {}

    public function on(Centre $centre): bool
    {
        return $this->updates->has(self::UPDATE, $centre);
    }

    /** @param  array{scheme: ?string, service: ?string, what: string, number: ?int, words: string, key: string}  $said */
    public function write(array $said, StaffMember $me): void
    {
        DB::transaction(function () use ($said, $me): void {
            DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', ["own-checks:{$me->centre_id}"]);

            if (OwnCheck::query()->where('key', $said['key'])->exists()) {
                return;
            }

            $said['what'] === 'always' && $said['scheme'] === null && $said['service'] === null && throw new Refusal('This would warn on every claim, and then nobody reads it. Choose a medical aid or a service.');
            $said['service'] === null || Service::query()->whereKey($said['service'])->exists() || throw new Refusal('This service is not there any more.');
            OwnCheck::query()->where('state', '<>', 'off')->count() < $this->rules->number('mostChecks') || throw new Refusal("There are {$this->rules->number('mostChecks')} already. Turn one off first.");
            OwnCheck::create(['scheme' => $said['scheme'], 'service_id' => $said['service'], 'what' => $said['what'], 'number' => $this->rules->checks[$said['what']]['number'] === null ? null : $said['number'], 'words' => $said['words'], 'made_by' => $me->id, 'key' => $said['key']]);
            $this->log->centre($me, 'claim.check', ['what' => $said['words']]);
        });
    }

    public function turnOn(string $id, StaffMember $me): void
    {
        DB::transaction(function () use ($id, $me): void {
            $check = OwnCheck::query()->lockForUpdate()->findOrFail($id);
            $check->state === 'draft' || throw new Refusal('This one is turned on or thrown away already.');
            $check->made_by === $me->id && throw new Refusal('Somebody else turns it on. Two people look at it.');
            $check->update(['state' => 'on', 'on_by' => $me->id, 'on_at' => now()]);
            $this->log->centre($me, 'claim.check_on', ['what' => $check->words]);
        });
    }

    public function turnOff(string $id, StaffMember $me): void
    {
        DB::transaction(function () use ($id, $me): void {
            $check = OwnCheck::query()->lockForUpdate()->findOrFail($id);
            $check->state === 'off' && throw new Refusal('It is off already.');
            $check->update(['state' => 'off', 'off_by' => $me->id, 'off_at' => now()]);
            $this->log->centre($me, 'claim.check_off', ['what' => $check->words]);
        });
    }

    /** @return Collection<int, OwnCheck> Those that warn now. None when the function is off */
    public function active(?Centre $centre): Collection
    {
        return $centre === null || ! $this->on($centre) ? collect() : OwnCheck::query()->where('state', 'on')->orderBy('on_at')->orderBy('id')->get()->toBase();
    }

    /**
     * What to say about one claim. All in one line, so that somebody ticks it once after reading all of it.
     *
     * @param  Collection<int, OwnCheck>  $checks
     */
    public function warning(Claim $claim, Collection $checks, string $today): string
    {
        if ($checks->isEmpty()) {
            return '';
        }

        $facts = Tries::facts($claim, $today);

        return $checks->filter(fn (OwnCheck $c): bool => self::fits($c, $facts))->map(fn (OwnCheck $c): string => $c->words)->unique()->implode('. ');
    }

    /** @param  Facts  $f */
    public static function fits(OwnCheck $c, array $f): bool
    {
        if ($c->scheme !== null && SwitchGate::plain($c->scheme) !== SwitchGate::plain($f['scheme']) || $c->service_id !== null && ! in_array($c->service_id, $f['services'], true)) {
            return false;
        }

        return match ($c->what) {
            'always' => true, 'no_auth' => ! $f['auth'], 'no_referral' => ! $f['referral'], 'no_dependant' => ! $f['dependant'],
            'one_code' => $f['codes'] === 1, 'days' => $f['days'] > (int) $c->number, 'amount' => $f['cents'] > (int) $c->number, default => false,
        };
    }

    /**
     * On old claims: how often it would have warned about one that came back, and how often about one that was paid.
     *
     * @param  Collection<int, ClaimTry>  $tries
     * @return array{right: int, wrong: int}
     */
    public static function would(OwnCheck $c, Collection $tries): array
    {
        $hit = $tries->filter(fn (ClaimTry $t): bool => self::fits($c, $t->facts));
        $wrong = $hit->where('result', 'paid')->count();

        return ['right' => $hit->count() - $wrong, 'wrong' => $wrong];
    }
}
