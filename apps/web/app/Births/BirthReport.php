<?php

declare(strict_types=1);

namespace App\Births;

use App\Access\Ability;
use App\Care\CareBook;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Patients\Patient;
use App\Programmes\ProgrammeBook;
use App\Specialists\PeopleCareRules;
use App\Specialists\SpecialistBook;
use App\Updates\Updates;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;

/** Pages of the midwife: who has to be seen, and one birth with mother and baby. */
final readonly class BirthReport
{
    public function __construct(private PeopleCareRules $rules, private SpecialistBook $book, private Updates $updates) {}

    /** For the menu: signs of danger without an answer. */
    public function waiting(): int
    {
        return Birth::query()->whereNotNull('alert')->count();
    }

    /** @return array<string, mixed> */
    public function board(Centre $centre): array
    {
        $country = Country::of($centre->country);
        $today = $country->today();
        $births = Birth::query()->with(['patient' => fn ($q) => $q->withoutGlobalScope('real'), 'babies', 'checks'])->where(fn ($q) => $q->where('born_on', '>=', $today->copy()->subDays((int) $this->rules->births['showDays'])->toDateString())->orWhereNotNull('alert'))->orderByDesc('born_on')->limit(300)->get();
        $rows = [];
        $looked = 0;

        foreach ($births as $b) {
            $due = $this->due($b, $today);
            $open = array_values(array_filter($due, fn (array $d): bool => $d['state'] === 'due'));
            $missed = array_values(array_filter($due, fn (array $d): bool => $d['state'] === 'missed'));
            $next = array_find($due, fn (array $d): bool => $d['state'] === 'later');
            $looked += count(array_filter($due, fn (array $d): bool => $d['state'] === 'done'));
            $died = $b->babies->contains(fn (BirthBaby $x): bool => $x->about['died'] !== null);
            $names = $b->babies->map(fn (BirthBaby $x): string => $x->about['name'])->implode(' and ');
            $state = match (true) {
                $b->alert !== null => 'danger', $open !== [] => 'due', $missed !== [] => 'missed', default => 'fine'
            };
            $rows[] = [
                'id' => $b->id, 'patientId' => $b->patient_id, 'patient' => $b->patient->name(), 'number' => $b->patient->file_number, 'phone' => $b->patient->phone, 'what' => $died ? 'A baby has died. Look at the page before you call' : $names, 'state' => $state,
                'words' => match ($state) {
                    'danger' => $b->alert['now'] ?? false ? 'Danger: act now' : 'A sign: act soon', 'due' => $open[0]['title'].': '.implode(', ', array_unique(array_column(array_filter($open, fn (array $d): bool => $d['moment'] === $open[0]['moment']), 'name'))),
                    'missed' => "Not seen: {$missed[0]['title']}", default => $next === null ? 'All seen' : "Next: {$next['title']}",
                },
                'area' => ['danger' => 'support', 'due' => 'day', 'missed' => 'store', 'fine' => 'money'][$state], 'day' => $state === 'due' ? $open[0]['until'] : ($state === 'fine' && $next !== null ? $next['from'] : $b->born_on),
            ];
        }

        $rank = ['danger' => 0, 'due' => 1, 'missed' => 2, 'fine' => 3];
        usort($rows, fn (array $a, array $b): int => [$rank[$a['state']], $a['day']] <=> [$rank[$b['state']], $b['day']]);
        $first = array_key_first(SpecialistBook::months($country)).'-01';
        $half = Birth::query()->with('babies')->where('born_on', '>=', $first)->get();
        $checks = BirthCheck::query()->whereNull('undoes_id')->where('moment', 'week')->whereNull('baby_id')->where('day', '>=', $first)->pluck('day')->map(strval(...));
        $count = fn (string $s): int => count(array_filter($rows, fn (array $r): bool => $r['state'] === $s));

        return [
            'rows' => $rows, 'numbers' => ['danger' => $count('danger'), 'due' => $count('due'), 'missed' => $count('missed'), 'month' => $half->filter(fn (Birth $b): bool => str_starts_with($b->born_on, $today->format('Y-m')))->count()],
            'months' => SpecialistBook::perMonth($half->map(fn (Birth $b): string => $b->born_on), $checks, $country),
            'kinds' => array_values($half->countBy(fn (Birth $b): string => (string) $this->rules->births['ways'][$b->about['way']])->sortDesc()->map(fn (int $n, string $name): array => ['name' => $name, 'value' => $n])->values()->all()),
        ];
    }

    /** @return array<string, mixed> */
    public function file(Birth $birth, Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $mother = $birth->patient()->withoutGlobalScope('real')->firstOrFail();
        $this->book->read('birth', $mother, $me);
        $names = StaffMember::query()->pluck('name', 'id');
        $birth->load(['babies', 'checks']);
        $undone = $birth->checks->whereNotNull('undoes_id')->keyBy('undoes_id');

        return [
            'id' => $birth->id, 'mother' => $this->book->who($mother), 'day' => $birth->born_on, ...$birth->about,
            'babies' => array_values($birth->babies->map(fn (BirthBaby $b): array => ['id' => $b->id, 'patientId' => $b->patient_id, 'here' => $b->about['died'] === null, ...$b->about])->all()),
            'checks' => array_values($birth->checks->whereNull('undoes_id')->sortByDesc('day')->map(fn (BirthCheck $c): array => ['id' => $c->id, 'who' => $c->baby_id ?? 'mother', 'moment' => $c->moment, 'day' => $c->day, 'items' => (object) $c->body['items'], 'signs' => $c->body['signs'], 'words' => $c->body['words'], 'by' => (string) $names->get($c->made_by), 'gone' => $undone->get($c->id)?->body['words']])->all()),
            'due' => $this->due($birth, $country->today()), 'alert' => $birth->alert, 'paper' => Carbon::parse($birth->born_on)->addDays((int) $this->rules->births['paperDays'])->toDateString(),
            'programmes' => $this->updates->has(ProgrammeBook::UPDATE, $centre), 'lines' => $this->book->lines('birth', $mother, $country), 'may' => $me->may(Ability::CareForBirths),
        ];
    }

    /**
     * In the file of the mother, and in the file of the baby.
     *
     * @return ?array{key: string, title: string, words: string, path: string}
     */
    public function card(Patient $patient, StaffMember $me): ?array
    {
        $files = CareBook::files($patient);
        $baby = BirthBaby::query()->whereIn('patient_id', $files)->latest()->first();
        $birth = $baby === null ? Birth::query()->with('babies')->whereIn('patient_id', $files)->orderByDesc('born_on')->first() : Birth::query()->with('patient')->findOrFail($baby->birth_id);

        if ($birth === null) {
            return $me->may(Ability::CareForBirths) && $patient->sex !== 'male' && Carbon::parse($patient->birth_date)->age >= 10 ? ['key' => 'births', 'title' => 'Birth', 'words' => 'Write down a birth', 'path' => "/centre/births/new/{$patient->id}"] : null;
        }

        $born = Carbon::parse($birth->born_on)->format('j M Y');

        return ['key' => 'births', 'title' => $baby === null ? 'Baby' : 'Mother', 'path' => "/centre/births/{$birth->id}", 'words' => match (true) {
            $baby !== null => $birth->patient->name(),
            // Whoever opens this file reads it before asking how the baby is.
            $birth->babies->contains(fn (BirthBaby $b): bool => $b->about['died'] !== null) => "Born {$born}. A baby has died",
            default => $birth->babies->map(fn (BirthBaby $b): string => $b->about['name'])->implode(' and ').", born {$born}",
        }];
    }

    /** @return list<array{who: string, name: string, moment: string, title: string, from: string, until: string, state: string}> */
    private function due(Birth $birth, Carbon $today): array
    {
        /** @var Collection<int, BirthCheck> $checks */
        $checks = $birth->checks;
        $gone = $checks->pluck('undoes_id')->filter()->all();
        $real = $checks->whereNull('undoes_id')->reject(fn (BirthCheck $c): bool => in_array($c->id, $gone, true));
        $people = [['mother', $birth->patient->first_name], ...$birth->babies->filter(fn (BirthBaby $b): bool => $b->about['died'] === null)->map(fn (BirthBaby $b): array => [$b->id, $b->about['name']])->values()->all()];
        $day = $today->toDateString();
        $rows = [];

        foreach ($this->rules->births['moments'] as $m) {
            [$from, $until] = array_map(fn (int $n): string => Carbon::parse($birth->born_on)->addDays($n)->toDateString(), [$m['from'], $m['until']]);

            foreach ($people as [$who, $name]) {
                $done = $real->contains(fn (BirthCheck $c): bool => $c->moment === $m['key'] && ($c->baby_id ?? 'mother') === $who);
                $rows[] = ['who' => $who, 'name' => $name, 'moment' => $m['key'], 'title' => $m['title'], 'from' => $from, 'until' => $until, 'state' => $done ? 'done' : ($day < $from ? 'later' : ($day <= $until ? 'due' : 'missed'))];
            }
        }

        return $rows;
    }
}
