<?php

declare(strict_types=1);

namespace App\OwnStart;

use App\Activity\ActivityLog;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\Country\Country;
use App\Identity\Account;
use App\Identity\HqMember;
use App\Identity\Phone;
use App\Joining\JoinRequest;
use App\Launch\LaunchGate;
use App\Messages\Messenger;
use App\Packages\Invoices;
use App\Refusal;
use App\Security\CentreKeys;
use App\Start\CentreStart;
use App\Tenancy\CentreContext;
use App\Watch\Eyes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * A doctor begins alone, with a phone number that is proven by a code. Set-up and practice are open at once.
 * Real patients come only after a person of HQ has looked up doctor and practice.
 */
final readonly class Beginning
{
    /** Numbers, prices, address, hours, and one exercise. */
    public const int STEPS = 5;

    public function __construct(private OwnStartRules $rules, private CentreKeys $keys, private CentreContext $context, private Team $team, private ActivityLog $log, private LaunchGate $gate, private Messenger $messenger, private Invoices $invoices) {}

    /** What stands beside a request after sign-in: begin, go on, or nothing. */
    public function offer(JoinRequest $r): string
    {
        $begun = $r->trying_centre_id !== null && Centre::query()->whereKey($r->trying_centre_id)->where('status', TryingGate::STATUS)->exists();

        return $begun ? 'go' : ($r->isOpen() && $r->package === OwnStartRules::PACKAGE && $this->rules->closed() === null ? 'begin' : '');
    }

    /** @return string The centre, begun now or before */
    public function begin(Account $account, int $number): string
    {
        return DB::transaction(function () use ($account, $number): string {
            DB::select("select pg_advisory_xact_lock(hashtext('own-start'))");
            $r = JoinRequest::query()->where(['phone_index' => $account->phone_index, 'number' => $number])->lockForUpdate()->firstOrFail();
            $offer = $this->offer($r);

            if ($offer === 'go') {
                return (string) $r->trying_centre_id;
            }

            $offer === 'begin' || throw new Refusal($this->rules->closed() ?? 'This request is answered already. Look at the page Where to.');
            $now = $this->rules->now();
            $today = Country::here()->today();
            OwnStart::query()->where('begun_at', '>=', $today->copy()->utc())->count() >= $now['perDay'] && throw new Refusal('Many doctors have begun today. Try again tomorrow. Your request is safe with us, and we call you.');
            Eyes::used() >= config()->integer('platform.cell_room') && throw new Refusal('There is no room at this moment. Your request is safe with us, and we call you.');
            $centre = Centre::create(['name' => $r->centre_name, 'package' => $r->package, 'cell' => config()->string('platform.cell'), 'country' => config()->string('platform.country'), 'status' => TryingGate::STATUS, 'locked_key' => $this->keys->newLockedKey()]);
            $this->context->run($centre->id, function () use ($r, $centre): void {
                $me = $this->team->invite(Phone::from($r->phone, config()->string('platform.country')), $r->contact_name, ['centre-owner', 'doctor-and-solo-gp'], null);
                $me->update(['status' => 'active', 'first_opened_at' => now()]);
                DB::table('workplaces')->where(['account_id' => $me->account_id, 'centre_id' => $centre->id])->update(['invitation_ends_at' => null]);
            });
            $centre->update(['first_opened_at' => now()]);
            OwnStart::create(['for_centre_id' => $centre->id, 'begun_at' => now(), 'moved_at' => now(), 'kept_until' => $today->copy()->addDays($now['keepDays'])->toDateString()]);
            $r->update(['trying_centre_id' => $centre->id]);

            return $centre->id;
        });
    }

    /** The numbers that a person of HQ looks up. After a no, the corrected ones begin a new check. */
    public function numbers(Centre $centre, string $council, ?string $practice, StaffMember $me): void
    {
        DB::transaction(function () use ($centre, $council, $practice, $me): void {
            $r = $this->request($centre, true);

            if (! $r->isOpen()) {
                $again = JoinRequest::create([...$r->only(['centre_name', 'town', 'package', 'contact_name', 'phone', 'phone_index']), 'trying_centre_id' => $centre->id]);
                $r->update(['trying_centre_id' => null]);
                $r = $again;
            }

            // A number that changes has to be looked up again.
            $same = $r->council_number === $council && $r->practice_number === $practice;
            $r->update(['council_number' => $council, 'practice_number' => $practice, ...($same ? [] : ['checks' => array_values(array_diff($r->checks, ['practice', 'council']))])]);
            OwnStart::query()->whereKey($centre->id)->update(['sent_at' => now(), 'moved_at' => now()]);
            $this->log->centre($me, 'own-start.sent');
        });
    }

    /** Called by HQ after all checks, inside its transaction. The centre keeps everything that was set up. */
    public function open(JoinRequest $r, string $name, HqMember $by): Centre
    {
        $this->gate->letCentreIn();
        $centre = Centre::query()->where('status', TryingGate::STATUS)->lockForUpdate()->findOrFail($r->trying_centre_id);
        $row = OwnStart::query()->lockForUpdate()->findOrFail($centre->id);
        $free = $this->rules->now()['freeDays'];
        // For everybody else its life begins now: the first days are counted from here.
        $centre->forceFill(['name' => $name, 'status' => 'active', 'created_at' => now()])->save();
        app(TryingGate::class)->forget();
        CentreStart::query()->whereKey($centre->id)->update(['moved_at' => now()]);
        $row->update(['opened_at' => now(), 'moved_at' => now(), 'free_days' => $free, 'free_until' => Country::of($centre->country)->today()->addDays($free)->toDateString()]);
        $this->log->hq($by, 'centre.opened', ['centre' => $name, 'package' => $centre->package, 'cell' => $centre->cell]);
        $this->messenger->fromHq('own_open', ['name' => $r->contact_name, 'centre' => $name, 'link' => route('sign-in')], $r->phone, "centre:{$centre->id}");

        return $centre;
    }

    /** Nobody pays without this yes. The first invoice is for a whole month after the free days. */
    public function goOn(Centre $centre, int $seen, StaffMember $me): Carbon
    {
        return DB::transaction(function () use ($centre, $seen, $me): Carbon {
            $row = $this->opened($centre);
            $row->answer === 'yes' && throw new Refusal('You have said yes already.');
            $from = $this->paysFrom($row, $centre);
            $sum = $this->invoices->sum($centre, $from->toDateString());
            $sum['total'] === $seen || throw new Refusal('The price has changed since you opened this page. Look at it again.');
            $row->update(['answer' => 'yes', 'price_cents' => $sum['total'], 'pays_from' => $from->toDateString(), 'answered_by' => $me->name, 'answered_at' => now(), 'words' => null]);
            DB::table('centre_accounts')->upsert(['for_centre_id' => $centre->id, 'billed_from' => $from->toDateString(), 'created_at' => now(), 'updated_at' => now()], ['for_centre_id'], ['billed_from', 'updated_at']);
            $this->log->centre($me, 'own-start.yes');

            return $from;
        });
    }

    /** No reason has to be given. Nothing closes: files of patients are never locked because of money. HQ calls. */
    public function stop(Centre $centre, string $words, StaffMember $me): void
    {
        DB::transaction(function () use ($centre, $words, $me): void {
            $row = $this->opened($centre);
            $row->answer === 'no' && throw new Refusal('You have said so already. We call you.');
            $row->answer === 'yes' && $row->pays_from <= Country::of($centre->country)->today()->toDateString() && throw new Refusal('Invoices have begun. Ask us under Help, and we end it together with you.');
            $row->update(['answer' => 'no', 'price_cents' => null, 'pays_from' => null, 'answered_by' => $me->name, 'answered_at' => now(), 'words' => $words === '' ? null : $words]);
            DB::table('centre_accounts')->where('for_centre_id', $centre->id)->update(['billed_from' => null, 'updated_at' => now()]);
            $this->log->centre($me, 'own-start.no');
        });
    }

    public function paysFrom(OwnStart $row, Centre $centre): Carbon
    {
        $today = Country::of($centre->country)->today();
        $last = $row->free_until === null || $row->free_until < $today->toDateString() ? $today : Carbon::parse($row->free_until, $today->getTimezone());

        return $last->copy()->startOfMonth()->addMonth();
    }

    /** What was begun and never sent is thrown away with its key, together with its practice. */
    public function endOld(): int
    {
        $n = 0;

        foreach (OwnStart::query()->whereNull('sent_at')->whereNull('ended_at')->where('kept_until', '<', Country::here()->today()->toDateString())->pluck('for_centre_id') as $id) {
            $n += DB::transaction(function () use ($id): int {
                $row = OwnStart::query()->lockForUpdate()->whereKey($id)->firstOrFail();

                if ($row->sent_at !== null || $row->ended_at !== null) {
                    return 0;
                }

                Centre::query()->where('practice_of', $id)->update(['status' => 'retired', 'locked_key' => '']);
                Centre::query()->whereKey($id)->where('status', TryingGate::STATUS)->update(['status' => 'retired', 'locked_key' => '']);
                DB::table('workplaces')->where('centre_id', $id)->delete();
                JoinRequest::query()->where('trying_centre_id', $id)->update(['trying_centre_id' => null]);
                $row->update(['ended_at' => now()]);

                return 1;
            });
        }

        return $n;
    }

    public function request(Centre $centre, bool $lock = false): JoinRequest
    {
        return JoinRequest::query()->where('trying_centre_id', $centre->id)->when($lock, fn ($q) => $q->lockForUpdate())->latest()->latest('number')->firstOrFail();
    }

    private function opened(Centre $centre): OwnStart
    {
        $row = OwnStart::query()->lockForUpdate()->findOrFail($centre->id);
        $row->opened_at !== null && $centre->status === 'active' || throw new Refusal('First we open your practice.');

        return $row;
    }
}
