<?php

declare(strict_types=1);

namespace App\LocalRules;

use App\Access\Ability;
use App\Access\RoleBook;
use App\Activity\ActivityLog;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Refusal;
use App\Scripts\Prescriber;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Who may work, as the register of the council says. A person of the centre looks there. The program stops nobody: the centre decides.
 *
 * @phpstan-type State 'missing'|'changed'|'no'|'over'|'soon'|'limits'|'ok'|'none'
 */
final readonly class RegisterDesk
{
    public function __construct(private LocalRules $rules, private RoleBook $roles, private ActivityLog $log) {}

    /** @return list<array<string, mixed>> Who needs somebody stands on top */
    public function rows(Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $today = $country->today();
        $numbers = Prescriber::query()->get()->toBase()->mapWithKeys(fn (Prescriber $p): array => [$p->staff_member_id => $p->details['registration']]);
        $looks = RegisterLook::query()->orderBy('id')->get()->toBase()->keyBy('staff_member_id');
        $names = StaffMember::query()->pluck('name', 'id');
        $order = array_flip(['no', 'over', 'missing', 'changed', 'limits', 'soon', 'ok', 'none']);
        $alone = $this->alone($me);
        $rows = $this->people()->map(function (StaffMember $m) use ($numbers, $looks, $names, $me, $today, $alone): array {
            $l = $looks->get($m->id);
            $own = (string) $numbers->get($m->id, '');

            return [
                'id' => $m->id, 'name' => $m->name, 'work' => implode(', ', array_map($this->roles->title(...), array_values(array_intersect($m->roles, $this->rules->register)))), 'number' => $own !== '' ? $own : ($l === null ? '' : $l->body['number']), 'mine' => $m->id === $me->id && ! $alone,
                'state' => $this->state($l, $own, $today->toDateString(), $today->copy()->addDays($this->rules->number('warnDays'))->toDateString()),
                'last' => $l === null ? null : ['result' => $l->result, 'number' => $l->body['number'], 'how' => $l->body['how'], 'words' => $l->body['words'], 'on' => $l->looked_on, 'until' => $l->until, 'alone' => $l->alone, 'by' => (string) $names->get($l->made_by)],
            ];
        })->all();
        usort($rows, fn (array $a, array $b): int => [$order[$a['state']], $a['name'], $a['id']] <=> [$order[$b['state']], $b['name'], $b['id']]);

        return $rows;
    }

    /** The number of a person as it was looked up, for a paper. Null: nobody has looked, or it does not count. */
    public function numberOf(StaffMember $m): ?string
    {
        $l = RegisterLook::query()->where('staff_member_id', $m->id)->orderByDesc('id')->first();

        return $l !== null && in_array($l->result, ['yes', 'limits'], true) ? $l->body['number'] : (Prescriber::of($m->id)?->details['registration'] ?: null);
    }

    /** @param  array{result: 'yes'|'limits'|'no'|'none', number: string, how: string, words: ?string, on: string, until: ?string}  $said */
    public function look(string $member, array $said, Centre $centre, StaffMember $me): void
    {
        $of = $this->people()->first(fn (StaffMember $m): bool => $m->id === $member) ?? abort(404);
        $of->id !== $me->id || $this->alone($me) || throw new Refusal('Nobody looks up the own number. Ask a colleague.');
        $country = Country::of($centre->country);
        $council = $country->offices['council'];
        $errors = array_filter([
            'number' => $said['result'] !== 'none' && preg_match('/'.str_replace('/', '\/', $council['pattern']).'/i', $said['number']) !== 1 ? "Type it as the council writes it, for example {$council['example']}." : null,
            'words' => in_array($said['result'], ['limits', 'no', 'none'], true) && $said['words'] === null ? 'Write what stood there.' : null,
            'until' => $said['until'] !== null && $said['until'] < $said['on'] ? 'This day is before the day on which you looked.' : null,
        ]);
        $errors === [] || throw ValidationException::withMessages($errors);
        RegisterLook::create(['staff_member_id' => $of->id, 'result' => $said['result'], 'body' => ['number' => $said['result'] === 'none' ? '' : $said['number'], 'how' => $said['how'], 'words' => $said['words']], 'looked_on' => $said['on'], 'until' => $said['until'], 'alone' => $of->id === $me->id, 'made_by' => $me->id]);
        $this->log->centre($me, 'register.looked', ['who' => $of->name]);
    }

    /** A doctor who works alone has no colleague. Then the own look counts, and the page says so. */
    private function alone(StaffMember $me): bool
    {
        return StaffMember::query()->where('status', 'active')->whereKeyNot($me->id)->get()->doesntContain(fn (StaffMember $m): bool => $m->may(Ability::KeepRegister));
    }

    /** @return State */
    private function state(?RegisterLook $l, string $own, string $today, string $soon): string
    {
        $same = fn (string $a, string $b): bool => preg_replace('/[^A-Z0-9]/', '', mb_strtoupper($a)) === preg_replace('/[^A-Z0-9]/', '', mb_strtoupper($b));

        return match (true) {
            $l === null => 'missing', $l->result === 'no' => 'no', $l->result === 'none' => 'none',
            // The person has typed another number since somebody looked.
            $own !== '' && ! $same($own, $l->body['number']) => 'changed',
            $l->until !== null && $l->until < $today => 'over', $l->until !== null && $l->until <= $soon => 'soon', $l->result === 'limits' => 'limits', default => 'ok'
        };
    }

    /** @return Collection<int, StaffMember> */
    private function people(): Collection
    {
        return StaffMember::query()->where('status', 'active')->orderBy('id')->get()->toBase()->filter(fn (StaffMember $m): bool => array_intersect($m->roles, $this->rules->register) !== [])->values();
    }
}
