<?php

declare(strict_types=1);

namespace App\Centres;

use App\Access\RoleBook;
use App\Activity\ActivityLog;
use App\Identity\Account;
use App\Identity\HqMember;
use App\Identity\Passwords;
use App\Identity\Phone;
use App\Messages\Messenger;
use App\Refusal;
use App\Teaching\ChampionDesk;
use App\Tenancy\CentreContext;
use Illuminate\Support\Facades\DB;

/** Who works at the current centre, and in which roles. */
final readonly class Team
{
    public function __construct(private CentreContext $context, private RoleBook $roles, private ActivityLog $log, private Messenger $messenger) {}

    /** @param  list<string>  $roles */
    public function invite(Phone $phone, string $name, array $roles, ?StaffMember $by): StaffMember
    {
        $this->checkRoles($roles, $by);
        $account = Account::forPhone($phone);

        if (StaffMember::query()->where('account_id', $account->id)->exists()) {
            throw new Refusal('This phone number is already in your team. Change the person in the list instead.');
        }

        $member = StaffMember::create(['account_id' => $account->id, 'name' => $name, 'phone' => (string) $phone, 'roles' => $roles, 'status' => 'invited', 'invited_at' => now()]);
        $this->addWorkplace($member);
        $this->log->centre($by, 'team.invited', ['person' => $name, 'roles' => $this->titles($roles)]);
        // The first owner is invited by HQ: see OpenCentre.
        $by === null || $this->tell($member);

        return $member;
    }

    /** @param  list<string>  $roles */
    public function changeRoles(StaffMember $member, array $roles, StaffMember $by): void
    {
        $this->checkCanChange($member, $by);
        $this->checkRoles($roles, $by);

        if ($member->isOwner() && ! in_array('centre-owner', $roles, true)) {
            $this->keepAnOwner($member);
        }

        $before = $member->roles;
        $member->update(['roles' => $roles]);
        $this->log->centre($by, 'team.roles', ['person' => $member->name, 'before' => $this->titles($before), 'now' => $this->titles($roles)]);
    }

    /** Access stops at once: the next click of this person is refused. */
    public function stop(StaffMember $member, StaffMember $by): void
    {
        $this->checkCanChange($member, $by);

        if ($member->isOwner()) {
            $this->keepAnOwner($member);
        }

        $member->update(['status' => 'stopped']);
        app(ChampionDesk::class)->left($member);
        DB::table('workplaces')->where(['account_id' => $member->account_id, 'centre_id' => $member->centre_id])->delete();
        $this->log->centre($by, 'team.stopped', ['person' => $member->name]);
    }

    /** The person deletes the own account. The name stays with what this person did here. */
    public function leave(Account $account): void
    {
        foreach (StaffMember::query()->where('account_id', $account->id)->get() as $member) {
            $member->isOwner() && $member->status === 'active' && $this->keepAnOwner($member);
            $member->update(['status' => 'stopped']);
            app(ChampionDesk::class)->left($member);
            DB::table('workplaces')->where(['account_id' => $account->id, 'centre_id' => $member->centre_id])->delete();
            $this->log->centre($member, 'team.left', ['person' => $member->name]);
        }
    }

    public function letBackIn(StaffMember $member, StaffMember $by): void
    {
        $this->checkCanChange($member, $by);
        $member->update(['status' => 'active']);
        $this->addWorkplace($member);
        $this->log->centre($by, 'team.returned', ['person' => $member->name]);
    }

    /** Seven new days for somebody who has not come in yet. */
    public function inviteAgain(StaffMember $member, StaffMember $by): void
    {
        $this->checkCanChange($member, $by);
        $this->renew($member);
        $this->tell($member);
        $this->log->centre($by, 'team.invited_again', ['person' => $member->name]);
    }

    /**
     * Somebody forgot the password and has no app. The owner has spoken to this person, so a code to the phone is enough for one day.
     * Not for people who work elsewhere too: one centre must not open the door of another one.
     */
    public function newPassword(StaffMember $member, StaffMember $by): void
    {
        $this->checkCanChange($member, $by);
        $account = Account::query()->find($member->account_id);

        if ($account === null || $member->status !== 'active') {
            throw new Refusal('This person has not come in yet. They choose a password at the first sign-in.');
        }

        if ($member->isOwner() || HqMember::query()->where('account_id', $account->id)->exists() || DB::table('workplaces')->where('account_id', $account->id)->count() > 1) {
            throw new Refusal('This person owns a centre or works in another place too. Only support of HQ can help here.');
        }

        app(Passwords::class)->release($account, $by->name);
        $this->log->centre($by, 'team.password_released', ['person' => $member->name]);
    }

    /** Asked for by HQ when the first owner came too late. */
    public function inviteOwnerAgain(): StaffMember
    {
        $owner = StaffMember::query()->where('status', 'invited')->whereJsonContains('roles', 'centre-owner')->oldest()->firstOrFail();
        $this->renew($owner);
        $this->log->centre(null, 'team.invited_again', ['person' => $owner->name]);

        return $owner;
    }

    private function tell(StaffMember $member): void
    {
        $centre = Centre::query()->findOrFail($this->context->requireCentreId());
        $this->messenger->toStaff('staff_invited', ['name' => $member->name, 'centre' => $centre->name, 'link' => route('sign-in')], $member->phone);
    }

    private function renew(StaffMember $member): void
    {
        if ($member->status !== 'invited') {
            throw new Refusal('This person has come in already.');
        }

        $member->update(['invited_at' => now()]);
        $this->addWorkplace($member);
    }

    private function addWorkplace(StaffMember $member): void
    {
        DB::table('workplaces')->upsert(['account_id' => $member->account_id, 'centre_id' => $member->centre_id, 'created_at' => now(), 'invitation_ends_at' => $member->invitationEnds()], ['account_id', 'centre_id'], ['invitation_ends_at']);
    }

    /** @param  list<string>  $roles */
    private function checkRoles(array $roles, ?StaffMember $by): void
    {
        $centre = Centre::query()->findOrFail($this->context->requireCentreId());

        if ($roles === [] || array_diff($roles, $this->roles->roleKeysOf($centre->package)) !== []) {
            throw new Refusal('Your package does not include this role. The owner can add it.');
        }

        if ($by !== null && in_array('centre-owner', $roles, true) && ! $by->isOwner()) {
            throw new Refusal('Only an owner can make someone else an owner.');
        }
    }

    private function checkCanChange(StaffMember $member, StaffMember $by): void
    {
        if ($member->is($by)) {
            throw new Refusal('You cannot change your own access. Ask another owner or manager.');
        }

        if ($member->isOwner() && ! $by->isOwner()) {
            throw new Refusal('Only an owner can change an owner.');
        }
    }

    private function keepAnOwner(StaffMember $leaving): void
    {
        // The lock makes two owners who remove each other at the same moment wait for one another.
        $owners = StaffMember::query()->where('status', 'active')->whereJsonContains('roles', 'centre-owner')->lockForUpdate()->pluck('id');

        if ($owners->reject(fn (string $id): bool => $id === $leaving->id)->isEmpty()) {
            throw new Refusal('A centre needs at least one active owner.');
        }
    }

    /** @param  list<string>  $roles */
    private function titles(array $roles): string
    {
        return implode(', ', array_map($this->roles->title(...), $roles));
    }
}
