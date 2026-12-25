<?php

declare(strict_types=1);

namespace App\Reports;

use App\Access\Ability;
use App\Access\RoleBook;
use App\Activity\ActivityLog;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Look\Looks;
use App\Messages\Messenger;
use App\Refusal;
use App\Updates\Updates;
use Illuminate\Support\Facades\DB;

/** Saved reports of a centre: keep, share by role, tell when a new one is ready. */
final readonly class ReportBook
{
    public function __construct(private ReportRules $rules, private ReportDesk $desk, private RoleBook $roles, private ActivityLog $log, private Messenger $messenger, private Looks $looks, private Updates $updates) {}

    /** @param  list<string>  $roles */
    public function save(?CentreReport $report, string $name, Question $q, array $roles, string $every, StaffMember $me): CentreReport
    {
        $this->desk->mayAsk($me, $q->measure, $q->split) || throw new Refusal('This report is for other roles. Ask the owner of your centre.');
        array_diff($roles, $this->rules->shareWith()) === [] || throw new Refusal('This role cannot open reports. Choose another one.');
        isset($this->rules->every()[$every]) || throw new Refusal('Choose when we send a message.');
        $facts = ['name' => $name, 'question' => $q->facts(), 'roles' => $roles, 'every' => $every];

        if ($report === null) {
            DB::select("select pg_advisory_xact_lock(hashtext('reports'))");
            CentreReport::query()->count() < $this->rules->number('mostSaved') || throw new Refusal('Your centre has '.$this->rules->number('mostSaved').' saved reports. Delete one that nobody needs.');
            $report = CentreReport::create([...$facts, 'made_by' => $me->id]);
        } else {
            $this->mine($report, $me);
            $report->update($facts);
        }

        $this->log->centre($me, 'report.saved', ['title' => $name, 'roles' => $this->who($roles)]);

        return $report;
    }

    public function delete(CentreReport $report, StaffMember $me): void
    {
        $this->mine($report, $me);
        $report->delete();
        $this->log->centre($me, 'report.deleted', ['title' => $report->name]);
    }

    /** @return list<array<string, mixed>> Only what this person can open */
    public function list(StaffMember $me): array
    {
        $names = StaffMember::query()->get()->keyBy('id');

        return array_values(CentreReport::query()->latest()->latest('id')->get()->filter(fn (CentreReport $r): bool => $this->mayOpen($r, $me))->map(fn (CentreReport $r): array => [
            'id' => $r->id, 'name' => $r->name, 'about' => $this->rules->measures[$r->question['measure']]['title'].', by '.mb_strtolower($this->rules->splits[$r->question['split']]['title']).', '.mb_strtolower($this->rules->periods()[$r->question['period']]['title']),
            'by' => $r->made_by === $me->id ? 'You' : $names->get($r->made_by)->name ?? 'Somebody who left', 'who' => $r->roles === [] ? 'Only the maker' : $this->who($r->roles), 'every' => $r->every,
        ])->all());
    }

    public function mayOpen(CentreReport $r, StaffMember $me): bool
    {
        // A block that a later version took away: the report stays saved, and is not shown.
        if (! isset($this->rules->measures[$r->question['measure']], $this->rules->splits[$r->question['split']], $this->rules->periods()[$r->question['period']])) {
            return false;
        }

        return ($r->made_by === $me->id || array_intersect($r->roles, $me->roles) !== []) && $this->desk->mayAsk($me, $r->question['measure'], $r->question['split']);
    }

    public function mayChange(CentreReport $r, StaffMember $me): bool
    {
        return $r->made_by === $me->id || $me->may(Ability::ManageTeam);
    }

    /** Inside the centre, each morning. The message has a link and no number: the answer waits behind the sign-in. */
    public function tell(Centre $centre): int
    {
        if (! $this->updates->has(ReportDesk::UPDATE, $centre)) {
            return 0;
        }

        $today = Country::of($centre->country)->today();
        $due = array_keys(array_filter(['week' => $today->isMonday(), 'month' => $today->day === 1]));

        if ($due === []) {
            return 0;
        }

        $reports = CentreReport::query()->whereIn('every', $due)->where(fn ($q) => $q->whereNull('told_on')->orWhere('told_on', '<', $today->toDateString()))->lockForUpdate()->get();

        if ($reports->isEmpty()) {
            return 0;
        }

        CentreReport::query()->whereKey($reports->modelKeys())->update(['told_on' => $today->toDateString()]);
        $sent = 0;

        // Several reports for one person are one message.
        foreach (StaffMember::query()->where('status', 'active')->get() as $person) {
            $count = $reports->filter(fn (CentreReport $r): bool => $this->mayOpen($r, $person))->count();

            if ($count > 0) {
                $this->messenger->toStaff('report_ready', ['centre' => $this->looks->of($centre)->name(), 'number' => (string) $count, 'link' => route('centre.reports')], $person->phone);
                $sent++;
            }
        }

        return $sent;
    }

    private function mine(CentreReport $r, StaffMember $me): void
    {
        $this->mayChange($r, $me) || throw new Refusal('Somebody else made this report. Save it under a new name to change it.');
    }

    /** @param  list<string>  $roles */
    private function who(array $roles): string
    {
        return implode(', ', array_map($this->roles->title(...), $roles));
    }
}
