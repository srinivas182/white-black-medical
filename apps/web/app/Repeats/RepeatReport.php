<?php

declare(strict_types=1);

namespace App\Repeats;

use App\Access\Ability;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Scripts\Prescription;
use App\Scripts\ScriptCode;
use App\Scripts\ScriptReport;
use App\Specialists\SpecialistBook;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Repeats and parcels in the shapes of the screens. The code of the patient stands on no page of the centre or the pharmacy. */
final readonly class RepeatReport
{
    private const int MOST = 200;

    public function __construct(private RepeatRules $rules, private AskDesk $asks) {}

    /** Patients who wait for an answer, for the menu. */
    public function waiting(): int
    {
        return RepeatAsk::query()->where('state', 'open')->count();
    }

    /** @return array<string, mixed> */
    public function board(Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $names = StaffMember::query()->pluck('name', 'id');
        $since = Carbon::parse(array_key_first(SpecialistBook::months($country)).'-01', $country->timezone)->utc();
        $month = now()->subDays(30);
        $day = fn (?Carbon $c): string => $c === null ? '' : $c->copy()->setTimezone($country->timezone)->toDateString();
        $asked = RepeatAsk::query()->where('created_at', '>=', $since)->whereNot('state', 'off')->get(['id', 'centre_id', 'state', 'created_at', 'due_at', 'answered_at']);
        // An answer that is still possible in time is neither good nor late.
        $judged = $asked->filter(fn (RepeatAsk $a): bool => $a->answered_at !== null || $a->due_at->isPast());
        $good = fn (RepeatAsk $a): bool => $a->inTime() === true;
        $recent = $judged->filter(fn (RepeatAsk $a): bool => $a->created_at->gte($month));
        $parcels = Parcel::query()->with(['patient', 'script'])->where(fn ($q) => $q->whereIn('state', Parcel::OPEN)->orWhere('created_at', '>=', $month))->latest()->orderByDesc('id')->limit(self::MOST)->get();
        $last = $parcels->filter(fn (Parcel $p): bool => $p->created_at->gte($month));
        $timed = $last->whereNotNull('in_time');
        $late = $parcels->filter(fn (Parcel $p): bool => $this->isLate($p));
        $ends = ['Collected at the counter' => $last->where('state', 'done')->where('way', 'counter')->count(), 'Handed over at the door' => $last->where('state', 'done')->where('way', 'home')->count(), 'Still ready or on the way' => $last->whereIn('state', Parcel::OPEN)->count(), 'Nobody collected it' => $last->where('state', 'back')->where('way', 'counter')->count(), 'Came back from the door' => $last->where('state', 'back')->where('way', 'home')->count()];

        return [
            'may' => ['write' => $me->may(Ability::Prescribe), 'come' => $me->may(Ability::SeeScripts)], 'answerDays' => $this->rules->number('answerDays'),
            'asks' => $this->open($centre), 'answered' => array_values(RepeatAsk::query()->with(['patient', 'script'])->whereIn('state', ['yes', 'no', 'come'])->orderByDesc('answered_at')->orderByDesc('id')->limit(5)->get()->map(fn (RepeatAsk $a): array => [...$this->ask($a, $country), 'by' => (string) $names->get($a->answered_by)])->all()),
            'parcels' => array_values($parcels->sortByDesc(fn (Parcel $p): bool => in_array($p->state, Parcel::OPEN, true))->values()->map(fn (Parcel $p): array => $this->parcel($p, $country))->all()),
            'empty' => $this->ranOut($country),
            'numbers' => ['open' => $this->waiting(), 'asked' => $asked->filter(fn (RepeatAsk $a): bool => $a->created_at->gte($month))->count(), 'answered' => self::percent($recent->filter($good)->count(), $recent->count()), 'ready' => self::percent($timed->where('in_time', true)->count(), $timed->count()), 'handed' => $last->where('state', 'done')->count(), 'parcels' => $last->count(), 'late' => $late->count()],
            'months' => SpecialistBook::perMonth($judged->filter($good)->map(fn (RepeatAsk $a): string => $day($a->created_at)), $judged->reject($good)->map(fn (RepeatAsk $a): string => $day($a->created_at)), $country),
            'ends' => $last->isEmpty() ? [] : array_map(fn (string $name, int $n): array => ['name' => $name, 'value' => $n], array_keys($ends), $ends),
        ];
    }

    /** @return list<array<string, mixed>> Who waits for an answer, the longest first */
    public function open(Centre $centre): array
    {
        $country = Country::of($centre->country);

        return array_values(RepeatAsk::query()->with(['patient', 'script'])->where('state', 'open')->oldest()->oldest('id')->limit(self::MOST)->get()->map(fn (RepeatAsk $a): array => $this->ask($a, $country))->all());
    }

    /**
     * The medicines of the old prescription, for the form of the new one. The doctor changes and signs.
     *
     * @return array{id: string, words: ?string, names: list<string>, items: list<array<string, string>>}
     */
    public function start(RepeatAsk $ask): array
    {
        return ['id' => $ask->id, 'words' => $ask->words, 'names' => $this->names($ask), 'items' => array_values(array_intersect_key(app(ScriptReport::class)->again($ask->script), array_flip($ask->lines)))];
    }

    /**
     * For the patient, next to one prescription.
     *
     * @param  Collection<int, Prescription>  $all
     * @return array<string, mixed>
     */
    public function mine(Prescription $script, Collection $all, Centre $centre): array
    {
        $country = Country::of($centre->country);
        $ask = RepeatAsk::query()->where('prescription_id', $script->id)->whereNot('state', 'off')->latest()->orderByDesc('id')->first();
        $parcel = Parcel::query()->where('prescription_id', $script->id)->latest()->orderByDesc('id')->first();
        $on = $this->asks->on($centre);
        $items = $script->read()['items'];
        $can = $this->asks->can($script, $all, $country->today()->toDateString());

        return [
            'repeat' => $on ? array_map(fn (array $i, int $n): array => ['can' => $can[$n], 'due' => Supply::due($i, $script->given->where('item', $n), $country)], $items, array_keys($items)) : null,
            'asked' => $ask === null ? null : ['state' => $ask->state, 'answer' => $ask->answer, 'until' => $this->at($ask->due_at, $country), 'names' => array_map(fn (int $n): string => $items[$n]['name'], $ask->lines)],
            'parcel' => $parcel === null || ($parcel->ended_at !== null && $parcel->ended_at->lt(now()->subDays(7))) ? null : [
                'state' => $parcel->state, 'way' => $parcel->way, 'pharmacy' => $parcel->who['pharmacy'], 'phone' => $parcel->who['phone'], 'bringer' => $parcel->bringer['name'] ?? '', 'since' => $this->at($parcel->sent_at ?? $parcel->created_at, $country), 'receiver' => $parcel->receiver ?? '', 'taker' => $parcel->taker === 'The patient' ? '' : (string) $parcel->taker, 'why' => $parcel->state === 'miss' ? (string) $parcel->why : '',
                'code' => in_array($parcel->state, ['ready', 'sent'], true) ? $parcel->code : '', 'names' => array_map(fn (array $i): string => $items[$i['line']]['name'], $parcel->items),
            ],
        ];
    }

    /** @return array<string, mixed> For the pharmacy that has the prescription open */
    public function pharmacy(Prescription $script, Centre $centre): array
    {
        $country = Country::of($centre->country);
        $parcel = Parcel::query()->where('prescription_id', $script->id)->whereIn('state', Parcel::OPEN)->first();
        $items = $script->read()['items'];

        return [
            'on' => $this->asks->on($centre),
            'lines' => array_map(fn (array $i, int $n): array => ['due' => Supply::due($i, $script->given->where('item', $n), $country), 'held' => Parcel::held($script->id, $n)], $items, array_keys($items)),
            'parcel' => $parcel === null ? null : [
                'state' => $parcel->state, 'way' => $parcel->way, 'cold' => $parcel->cold, 'since' => $this->at($parcel->sent_at ?? $parcel->created_at, $country), 'receiver' => $parcel->receiver ?? '', 'bringer' => $parcel->bringer, 'why' => (string) $parcel->why, 'locked' => $parcel->code_tries >= $this->rules->number('codeTries'),
                'carry' => $parcel->carry ?? '', 'picture' => $parcel->carry === null ? '' : ScriptCode::draw(route('drop.scan', $parcel->carry)),
                'items' => array_map(fn (array $i): string => "{$items[$i['line']]['name']} {$items[$i['line']]['strength']}, {$i['amount']} {$items[$i['line']]['unit']}", $parcel->items),
            ],
        ];
    }

    private function isLate(Parcel $p): bool
    {
        return in_array($p->state, Parcel::OPEN, true) && ($p->sent_at ?? $p->created_at)->lt(now()->subDays($this->rules->number($p->state === 'ready' ? 'keepDays' : 'waitDays')));
    }

    /** @return array<string, mixed> */
    private function ask(RepeatAsk $a, Country $country): array
    {
        return ['id' => $a->id, 'patient' => $a->patient->name(), 'patientId' => $a->patient_id, 'script' => $a->prescription_id, 'number' => $a->script->number, 'day' => $a->script->day, 'names' => $this->names($a), 'words' => $a->words, 'state' => $a->state, 'answer' => $a->answer, 'newId' => $a->new_id, 'at' => $this->at($a->created_at, $country), 'until' => $this->at($a->due_at, $country), 'late' => $a->answered_at === null && $a->due_at->isPast()];
    }

    /** @return array<string, mixed> */
    private function parcel(Parcel $p, Country $country): array
    {
        $end = $p->taker ?? $p->why;

        return ['id' => $p->id, 'script' => $p->prescription_id, 'number' => $p->script->number, 'patient' => $p->patient->name(), 'pharmacy' => $p->who['pharmacy'], 'phone' => $p->who['phone'], 'state' => $p->state, 'way' => $p->way, 'bringer' => $p->bringer['name'] ?? '', 'since' => $this->at($p->ended_at ?? $p->sent_at ?? $p->created_at, $country), 'end' => (string) $end, 'noCode' => (string) $p->no_code, 'late' => $this->isLate($p)];
    }

    /**
     * The day that the doctor wrote is over, a repeat is left, and nobody has made it ready.
     *
     * @return list<array<string, mixed>>
     */
    private function ranOut(Country $country): array
    {
        $today = $country->today()->toDateString();
        $held = Parcel::query()->whereIn('state', Parcel::OPEN)->pluck('prescription_id')->flip();
        $rows = [];

        foreach (Prescription::query()->with(['patient', 'given'])->whereNull('stopped_at')->where('ends_on', '>=', $today)->whereHas('given')->orderByDesc('number')->limit(self::MOST)->get() as $script) {
            $due = $held->has($script->id) ? null : self::firstDue($script, $country);
            $due !== null && $due < $today && $rows[] = ['script' => $script->id, 'number' => $script->number, 'patient' => $script->patient->name(), 'patientId' => $script->patient_id, 'phone' => (string) $script->patient->phone, 'due' => $due, 'days' => (int) Carbon::parse($due)->diffInDays(Carbon::parse($today))];
        }

        usort($rows, fn (array $a, array $b): int => [$a['due'], $a['number']] <=> [$b['due'], $b['number']]);

        return $rows;
    }

    /** The first day on which something of it is due. */
    public static function firstDue(Prescription $script, Country $country): ?string
    {
        $days = [];
        $today = $country->today()->toDateString();

        foreach ($script->read()['items'] as $n => $i) {
            $today <= $i['until'] && $days[] = Supply::due($i, $script->given->where('item', $n), $country);
        }

        $days = array_filter($days);

        return $days === [] ? null : min($days);
    }

    /** @return list<string> */
    private function names(RepeatAsk $a): array
    {
        $items = $a->script->read()['items'];

        return array_map(fn (int $n): string => trim("{$items[$n]['name']} {$items[$n]['strength']}"), $a->lines);
    }

    private function at(Carbon $c, Country $country): string
    {
        return $c->copy()->setTimezone($country->timezone)->format('Y-m-d H:i');
    }

    private static function percent(int $part, int $all): ?int
    {
        return $all === 0 ? null : (int) round(100 * $part / $all);
    }
}
