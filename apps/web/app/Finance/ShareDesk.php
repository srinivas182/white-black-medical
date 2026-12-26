<?php

declare(strict_types=1);

namespace App\Finance;

use App\Access\RoleBook;
use App\Activity\ActivityLog;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Prices\Service;
use App\Refusal;
use Illuminate\Support\Carbon;

/** What was agreed with each doctor, and one statement per month that the doctor says yes to. The centre pays at its own bank. */
final readonly class ShareDesk
{
    public function __construct(private ActivityLog $log, private Months $months, private Shares $shares, private RoleBook $roles) {}

    /** @param  array{basis: string, points: int, fixed: int, services: array<string, array{points?: int, cents?: int}>, words: string}  $terms */
    public function agree(StaffMember $doctor, string $from, array $terms, StaffMember $by): void
    {
        $this->months->alone();
        array_intersect($doctor->roles, $this->roles->roleKeysIn('care-team')) !== [] || throw new Refusal('Choose a person of the care team.');
        $last = DoctorStatement::query()->where('staff_member_id', $doctor->id)->max('month');

        // Bills of these months are worked out already. A new rule never reaches back into them.
        foreach (array_filter([is_string($last) ? $last : null, ...$this->months->closed()]) as $month) {
            $from > Months::end($month) || throw new Refusal(Months::title($month).' is worked out already. Choose a day after it.');
        }

        ShareTerm::create(['staff_member_id' => $doctor->id, 'from_on' => $from, 'terms' => $terms, 'made_by' => $by->id]);
        $this->shares->forget();
        // Never the numbers: more people read the activity than may see a share.
        $this->log->centre($by, 'share.terms', ['person' => $doctor->name, 'day' => $from]);
    }

    public function extra(StaffMember $doctor, string $month, int $cents, string $words, string $key, StaffMember $by): void
    {
        $this->months->alone();
        $this->months->mustBeOpen($month);

        if (ShareExtra::query()->where('key', $key)->exists()) {
            return;
        }

        $this->shares->termsOf($doctor->id)->isNotEmpty() || throw new Refusal('First write down what you agreed with this doctor.');
        ShareExtra::create(['staff_member_id' => $doctor->id, 'month' => $month, 'body' => ['cents' => $cents, 'words' => $words], 'made_by' => $by->id, 'key' => $key]);
        $this->log->centre($by, 'share.extra', ['person' => $doctor->name, 'month' => Months::title($month)]);
    }

    public function extraBack(string $id, StaffMember $by): void
    {
        $this->months->alone();
        $old = ShareExtra::query()->whereNull('undoes_id')->findOrFail($id);
        $this->months->mustBeOpen($old->month);
        ! ShareExtra::query()->where('undoes_id', $old->id)->exists() || throw new Refusal('This is taken back already.');
        ShareExtra::create([...$old->only(['staff_member_id', 'month', 'body']), 'undoes_id' => $old->id, 'made_by' => $by->id, 'key' => (string) str()->uuid()]);
    }

    public function send(StaffMember $doctor, string $month, Centre $centre, StaffMember $by): DoctorStatement
    {
        $this->months->alone();
        $country = Country::of($centre->country);
        $month < Months::of($country->today()->toDateString()) || throw new Refusal('The month goes on. You can send the statement from the first day of the next one.');
        $this->months->mustBeOpen($month);
        $body = $this->shares->month($doctor->id, $month, $country);
        $body['terms'] !== [] || throw new Refusal('First write down what you agreed with this doctor.');
        $last = $this->last($doctor->id, $month);

        if ($last !== null && $last->body == $body && $last->state !== 'asked') {
            throw new Refusal('Nothing has changed since the last statement.');
        }

        $last?->paid_on === null || throw new Refusal('This statement is paid. Put a change into the next month.');
        $statement = DoctorStatement::create(['staff_member_id' => $doctor->id, 'month' => $month, 'version' => ($last->version ?? 0) + 1, 'body' => $body, 'made_by' => $by->id]);
        $this->log->centre($by, 'share.sent', ['person' => $doctor->name, 'month' => Months::title($month)]);

        return $statement;
    }

    public function answer(string $id, bool $yes, string $words, StaffMember $me): DoctorStatement
    {
        $this->months->alone();
        $statement = $this->newest(DoctorStatement::query()->where('staff_member_id', $me->id)->findOrFail($id));
        $statement->state !== 'agreed' || throw new Refusal('You said yes already.');
        $yes || $words !== '' || throw new Refusal('Write what you want to know.');
        $statement->update(['state' => $yes ? 'agreed' : 'asked', 'answer' => $words === '' ? null : $words, 'answered_at' => now()]);
        $this->log->centre($me, $yes ? 'share.agreed' : 'share.asked', ['month' => Months::title($statement->month)]);

        return $statement;
    }

    public function paid(string $id, ?string $day, StaffMember $by): DoctorStatement
    {
        $this->months->alone();
        $statement = $this->newest(DoctorStatement::query()->findOrFail($id));
        $statement->state === 'agreed' || throw new Refusal('The doctor has not said yes to this statement.');

        if ($day === null) {
            ! BankMatch::query()->where(['kind' => 'statement', 'target_id' => $statement->id])->whereNull('undone_at')->exists() || throw new Refusal('A line of the bank belongs to it. Undo it at the bank first.');
        }

        $statement->update(['paid_on' => $day]);
        $this->log->centre($by, $day === null ? 'share.unpaid' : 'share.paid', ['person' => StaffMember::query()->findOrFail($statement->staff_member_id)->name, 'month' => Months::title($statement->month)]);

        return $statement;
    }

    /** @return array<string, mixed> */
    public function page(string $month, Centre $centre): array
    {
        $country = Country::of($centre->country);
        $today = $country->today()->toDateString();
        $sent = DoctorStatement::newest()->where('month', $month)->get()->keyBy('staff_member_id');
        $care = $this->roles->roleKeysIn('care-team');
        $known = $this->shares->people();
        $people = StaffMember::query()->orderBy('created_at')->orderBy('id')->get()->filter(fn (StaffMember $m): bool => in_array($m->id, $known, true) || ($m->status !== 'stopped' && array_intersect($m->roles, $care) !== []));
        $closed = $this->months->isClosed($month);

        return [
            'month' => $month, 'months' => $this->months->choices($country), 'closed' => $closed, 'ended' => $month < Months::of($today),
            'doctors' => array_values($people->map(function (StaffMember $m) use ($month, $country, $today, $sent): array {
                $terms = $this->shares->termsOn($m->id, $today);
                $next = $this->shares->termsOf($m->id)->last(fn (ShareTerm $t): bool => $t->from_on > $today);
                $now = $this->shares->termsOf($m->id)->isEmpty() ? null : $this->shares->month($m->id, $month, $country);
                $s = $sent->get($m->id);

                return [
                    'id' => $m->id, 'name' => $m->name, 'terms' => $terms === null ? null : $this->front($terms, $country), 'next' => $next === null ? null : $this->front($next, $country), 'preview' => $now === null ? null : ['base' => $now['base'], 'total' => $now['total']],
                    'statement' => $s === null ? null : ['id' => $s->id, 'state' => $s->state, 'total' => $s->total(), 'answer' => $s->answer ?? '', 'paid' => $s->paid_on],
                    'extras' => array_map(fn (ShareExtra $e): array => ['id' => $e->id, 'words' => $e->body['words'], 'cents' => $e->body['cents']], Shares::extras($m->id, $month)),
                ];
            })->all()),
            'services' => array_values(Service::query()->where('offered', true)->orderBy('name')->get()->map(fn (Service $s): array => ['id' => $s->id, 'name' => $s->name])->all()),
        ];
    }

    /** @return array<string, mixed> */
    public function statement(DoctorStatement $s, Country $country): array
    {
        return [
            'id' => $s->id, 'month' => $s->month, 'title' => Months::title($s->month), 'doctor' => StaffMember::query()->findOrFail($s->staff_member_id)->name, 'version' => $s->version, 'state' => $s->state, 'made' => $s->created_at->copy()->setTimezone($country->timezone)->toDateString(),
            'answer' => $s->answer ?? '', 'answered' => $s->answered_at?->copy()->setTimezone($country->timezone)->toDateString(), 'paid' => $s->paid_on, 'body' => $s->body, 'newest' => $this->last($s->staff_member_id, $s->month)?->id === $s->id,
        ];
    }

    /** @return array{list: list<array<string, mixed>>, terms: list<string>, now: ?array{title: string, base: int, total: int}, months: array{labels: list<string>, values: list<int>}} What a doctor sees: only the own numbers */
    public function mine(StaffMember $me, Country $country): array
    {
        $all = DoctorStatement::newest()->where('staff_member_id', $me->id)->orderByDesc('month')->limit(24)->get();
        $terms = $this->shares->termsOf($me->id);
        $month = Months::of($country->today()->toDateString());
        $now = $terms->isEmpty() ? null : $this->shares->month($me->id, $month, $country);
        $last = $all->take(12)->reverse();

        return [
            'list' => array_values($all->map(fn (DoctorStatement $s): array => ['id' => $s->id, 'title' => Months::title($s->month), 'state' => $s->state, 'total' => $s->total(), 'base' => (int) $s->body['base'], 'paid' => $s->paid_on])->all()),
            'terms' => array_values($terms->reverse()->take(5)->map(fn (ShareTerm $t): string => $this->shares->say($t, $country))->all()), 'now' => $now === null ? null : ['title' => Months::title($month), 'base' => $now['base'], 'total' => $now['total']],
            'months' => ['labels' => array_values($last->map(fn (DoctorStatement $s): string => Carbon::parse($s->month)->format('M'))->all()), 'values' => array_values($last->map(fn (DoctorStatement $s): int => $s->total())->all())],
        ];
    }

    /** Statements that wait for this person. Null: nothing was agreed with this person here. */
    public function waiting(StaffMember $me): ?int
    {
        return ShareTerm::query()->where('staff_member_id', $me->id)->exists() ? DoctorStatement::newest()->where(['staff_member_id' => $me->id, 'state' => 'sent'])->count() : null;
    }

    /** @return array<string, mixed> */
    private function front(ShareTerm $t, Country $country): array
    {
        $names = Service::query()->whereKey(array_keys($t->terms['services']))->get()->mapWithKeys(fn (Service $s): array => [$s->id => $s->name]);

        return [
            'id' => $t->id, 'from' => $t->from_on, 'basis' => $t->terms['basis'], 'percent' => $t->terms['points'] / 100, 'fixed' => $t->terms['fixed'], 'words' => $this->shares->say($t, $country).($t->terms['words'] === '' ? '' : " {$t->terms['words']}"), 'by' => StaffMember::query()->findOrFail($t->made_by)->name,
            'services' => array_map(fn (string $id, array $r): array => ['id' => $id, 'name' => $names[$id] ?? '', 'percent' => isset($r['points']) ? $r['points'] / 100 : null, 'cents' => $r['cents'] ?? null], array_keys($t->terms['services']), $t->terms['services']),
        ];
    }

    private function last(string $staff, string $month): ?DoctorStatement
    {
        return DoctorStatement::newest()->where(['staff_member_id' => $staff, 'month' => $month])->first();
    }

    private function newest(DoctorStatement $s): DoctorStatement
    {
        return $this->last($s->staff_member_id, $s->month)?->id === $s->id ? $s : throw new Refusal('There is a newer statement. Look at that one.');
    }
}
