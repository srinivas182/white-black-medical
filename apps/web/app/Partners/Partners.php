<?php

declare(strict_types=1);

namespace App\Partners;

use App\Activity\ActivityLog;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Identity\Account;
use App\Identity\HqMember;
use App\Identity\Phone;
use App\Joining\JoinRequest;
use App\Messages\Messenger;
use App\Prices\Money;
use App\Refusal;
use App\Updates\Updates;
use Illuminate\Support\Facades\DB;

/** HQ and its partners: who they are, what is agreed, which centres came through them, and what HQ owes them. */
final readonly class Partners
{
    public const string UPDATE = 'partners';

    /** Without letters and numbers that look alike. */
    private const string LETTERS = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    private const int MOST_PEOPLE = 30;

    public function __construct(private Updates $updates, private ActivityLog $log, private Messenger $messenger, private PartnerFees $fees) {}

    public function isThere(): bool
    {
        return $this->updates->out()->has(self::UPDATE) || $this->updates->rows()->get(self::UPDATE)?->state === 'done';
    }

    public function open(string $name, string $town, string $person, Phone $phone, HqMember $by): Partner
    {
        return DB::transaction(function () use ($name, $town, $person, $phone, $by): Partner {
            DB::select("select pg_advisory_xact_lock(hashtext('partners'))");
            Partner::query()->whereNull('off_at')->whereRaw('lower(name) = lower(?)', [$name])->exists() && throw new Refusal('A partner with this name is here already.');
            $partner = Partner::create(['name' => $name, 'town' => $town, 'country' => config()->string('platform.country'), 'code' => $this->code(), 'made_id' => $by->id]);
            $this->invite($partner, $person, $phone, 'lead');
            $this->log->hq($by, 'partner.opened', ['partner' => $name]);

            return $partner;
        });
    }

    public function invite(Partner $p, string $name, Phone $phone, string $role): void
    {
        DB::transaction(function () use ($p, $name, $phone, $role): void {
            $this->alone($p);
            $account = Account::forPhone($phone);
            $known = PartnerPerson::query()->where(['partner_id' => $p->id, 'account_id' => $account->id])->first();
            $known?->state === 'active' && throw new Refusal('This phone number is in the team already.');
            $known === null && PartnerPerson::query()->where('partner_id', $p->id)->count() >= self::MOST_PEOPLE && throw new Refusal('A team has room for '.self::MOST_PEOPLE.' people.');
            PartnerPerson::query()->updateOrCreate(['partner_id' => $p->id, 'account_id' => $account->id], ['name' => $name, 'phone' => (string) $phone, 'role' => $role, 'state' => 'invited', 'invited_at' => now()]);
            $this->messenger->fromHq('staff_invited', ['name' => $name, 'centre' => $p->name, 'link' => route('sign-in')], (string) $phone, "partner:{$p->id}");
        });
    }

    public function stopPerson(Partner $p, string $id, ?PartnerPerson $by): void
    {
        DB::transaction(function () use ($p, $id, $by): void {
            $this->alone($p);
            $person = PartnerPerson::query()->where('partner_id', $p->id)->findOrFail($id);
            $by !== null && $person->is($by) && throw new Refusal('You cannot stop your own access. Ask a colleague.');
            $person->update(['state' => 'stopped']);
        });
    }

    /** The link of the partner works no more. What is agreed for centres that came before goes on until HQ ends it for each one. */
    public function close(Partner $p, string $why, HqMember $by): void
    {
        DB::transaction(function () use ($p, $why, $by): void {
            $this->alone($p);
            $p->refresh()->off_at === null || throw new Refusal('This partner is ended already.');
            $p->update(['off_at' => now(), 'off_by' => $by->name, 'off_why' => $why]);
            PartnerTerm::query()->where('partner_id', $p->id)->whereNull('yes_at')->whereNull('off_at')->update(['off_at' => now(), 'off_why' => 'The partner is ended']);
            $this->log->hq($by, 'partner.ended', ['partner' => $p->name, 'why' => $why]);
        });
    }

    /** @param  array{from_month: string, percent: float, once_cents: int, months: int, target: int, words: string}  $said */
    public function propose(Partner $p, array $said, HqMember $by): void
    {
        DB::transaction(function () use ($p, $said, $by): void {
            $this->alone($p);
            $p->refresh()->off_at === null || throw new Refusal('This partner is ended.');
            $said['from_month'] < Country::of($p->country)->today()->startOfMonth()->toDateString() && throw new Refusal('An agreement cannot begin in a month that is over.');
            PartnerTerm::query()->where('partner_id', $p->id)->whereNull('yes_at')->whereNull('off_at')->update(['off_at' => now(), 'off_why' => 'A new one was written']);
            PartnerTerm::create([...$said, 'partner_id' => $p->id, 'made_id' => $by->id, 'made_by' => $by->name]);
            $this->log->hq($by, 'partner.terms', ['partner' => $p->name]);
        });
    }

    /** The second person of HQ, who looks after invoices. */
    public function second(Partner $p, string $term, HqMember $by): void
    {
        DB::transaction(function () use ($p, $term, $by): void {
            $t = $this->term($p, $term, 'hq');
            $t->made_id === $by->id && throw new Refusal('You wrote it. Somebody else has to agree.');
            $t->update(['second_id' => $by->id, 'second_by' => $by->name, 'second_at' => now()]);
            $this->log->hq($by, 'partner.agreed', ['partner' => $p->name]);
        });
    }

    public function answer(Partner $p, string $term, bool $yes, string $why, PartnerPerson $by): void
    {
        DB::transaction(function () use ($p, $term, $yes, $why, $by): void {
            $t = $this->term($p, $term, 'partner');
            $t->update($yes ? ['yes_by' => $by->name, 'yes_at' => now()] : ['off_at' => now(), 'off_why' => "{$by->name}: {$why}"]);
        });
    }

    public function dropTerm(Partner $p, string $term, string $why, HqMember $by): void
    {
        DB::transaction(function () use ($p, $term, $why, $by): void {
            $this->term($p, $term, null)->update(['off_at' => now(), 'off_why' => $why]);
            $this->log->hq($by, 'partner.dropped', ['partner' => $p->name, 'why' => $why]);
        });
    }

    /** For the public page where a centre asks to join. */
    public function byCode(string $code): ?Partner
    {
        return $code !== '' && $this->isThere() ? Partner::query()->where('code', strtoupper($code))->whereNull('off_at')->first() : null;
    }

    /** Called when HQ has said yes to a request. Nobody gets a fee for the own practice. */
    public function came(JoinRequest $r, Centre $centre): void
    {
        $r->partner_id === null || $this->ownPeople($r) || PartnerCentre::query()->whereKey($centre->id)->exists()
            || PartnerCentre::create(['for_centre_id' => $centre->id, 'partner_id' => $r->partner_id, 'since' => now()]);
    }

    /** Somebody of the partner asks for a practice of the partner. */
    public function ownPeople(JoinRequest $r): bool
    {
        return $r->partner_id !== null && DB::table('partner_people')->join('accounts', 'accounts.id', '=', 'partner_people.account_id')->where(['partner_people.partner_id' => $r->partner_id, 'accounts.phone_index' => $r->phone_index])->exists();
    }

    /** The owner of the centre decides. */
    public function share(Centre $centre, bool $yes, StaffMember $by): void
    {
        $link = PartnerCentre::query()->with('partner')->whereNull('ended_at')->findOrFail($centre->id);
        $link->update(['shares_at' => $yes ? now() : null]);
        $this->log->centre($by, $yes ? 'partner.shared' : 'partner.closed', ['name' => $link->partner->name]);
    }

    public function endCentre(Partner $p, string $centre, string $why, HqMember $by): void
    {
        $link = PartnerCentre::query()->with('centre')->where('partner_id', $p->id)->whereNull('ended_at')->findOrFail($centre);
        $link->update(['ended_at' => now(), 'ended_by' => $by->name, 'ended_why' => $why, 'shares_at' => null]);
        $this->log->hq($by, 'partner.centre', ['partner' => $p->name, 'centre' => $link->centre->name, 'why' => $why]);
    }

    /** @param  int  $seen  The sum that stood on the page. Another one in between is read first */
    public function paper(Partner $p, int $seen, HqMember $by): PartnerPaper
    {
        return DB::transaction(function () use ($p, $seen, $by): PartnerPaper {
            // The same lock as for invoices: no payment comes in between.
            DB::select("select pg_advisory_xact_lock(hashtext('hq-invoices'))");
            $this->alone($p);
            $open = $this->fees->open($p);
            $open['total'] > 0 || throw new Refusal('There is nothing to pay. What is below zero comes off the next paper.');
            $open['total'] === $seen || throw new Refusal('The sum has changed. Look at it again.');
            $paper = PartnerPaper::create(['partner_id' => $p->id, 'number' => (int) PartnerPaper::query()->where('partner_id', $p->id)->max('number') + 1, 'lines' => $open['ready'], 'total_cents' => $open['total'], 'made_id' => $by->id, 'made_by' => $by->name]);
            $this->log->hq($by, 'partner.paper', ['partner' => $p->name, 'amount' => Money::text($open['total'], Country::of($p->country)->sign)]);

            return $paper;
        });
    }

    /** HQ has paid at its own bank. This program sends no money. */
    public function paid(Partner $p, string $paper, string $day, HqMember $by): void
    {
        DB::transaction(function () use ($p, $paper, $day, $by): void {
            $row = PartnerPaper::query()->where('partner_id', $p->id)->lockForUpdate()->findOrFail($paper);
            $row->paid_on === null || throw new Refusal('This is written down already.');
            $row->made_id === $by->id && throw new Refusal('You wrote this paper. Somebody else pays it and says so.');
            $row->update(['paid_on' => $day, 'paid_id' => $by->id, 'paid_by' => $by->name]);
            $this->log->hq($by, 'partner.paid', ['partner' => $p->name, 'number' => (string) $row->number]);
        });
    }

    private function term(Partner $p, string $id, ?string $state): PartnerTerm
    {
        $t = PartnerTerm::query()->where('partner_id', $p->id)->lockForUpdate()->findOrFail($id);

        return in_array($t->state(), $state === null ? ['hq', 'partner'] : [$state], true) ? $t : throw new Refusal('This is answered already. Look at the page again.');
    }

    private function alone(Partner $p): void
    {
        DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', ["partner:{$p->id}"]);
    }

    private function code(): string
    {
        do {
            $code = implode('', array_map(fn (): string => self::LETTERS[random_int(0, strlen(self::LETTERS) - 1)], range(1, 8)));
        } while (Partner::query()->where('code', $code)->exists());

        return $code;
    }
}
