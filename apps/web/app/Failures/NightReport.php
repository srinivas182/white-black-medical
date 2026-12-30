<?php

declare(strict_types=1);

namespace App\Failures;

use App\Centres\Centre;
use App\Country\Country;
use App\Watch\Alarm;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Calls of hospitals: what the support sees, and what the hospital sees. */
final readonly class NightReport
{
    public function __construct(private FailRules $rules) {}

    /**
     * @param  array<array-key, string>  $alarms
     * @return array<string, array<string, mixed>>
     */
    public function ofAlarms(array $alarms): array
    {
        return NightCall::query()->whereIn('alarm_id', $alarms)->get()->mapWithKeys(fn (NightCall $c): array => [$c->alarm_id => ['by' => $c->name, 'phone' => $c->phone, 'words' => $c->words, 'real' => $c->practice_id === null, 'back' => $c->back_at === null ? null : (int) $c->created_at->diffInMinutes($c->back_at)]])->all();
    }

    /** @return array{real: int, practised: int, half: ?int, back: ?int, chart: array{labels: list<string>, night: list<int>, day: list<int>}} The last months */
    public function page(): array
    {
        $first = now(Country::zone())->startOfMonth()->subMonths($this->rules->number('chartMonths') - 1);
        $months = array_map(fn (int $n): Carbon => $first->copy()->addMonths($n), range(0, $this->rules->number('chartMonths') - 1));
        $calls = NightCall::query()->with('alarm')->where('created_at', '>=', $first)->get()->toBase();
        $taken = $calls->filter(fn (NightCall $c): bool => $c->alarm->taken_at !== null);
        $half = fn (Collection $of): int => (int) ceil((float) ($of->map(fn (NightCall $c): float => $c->created_at->diffInMinutes($c->alarm->taken_at))->median() ?? 0));
        $of = fn (bool $night): array => array_map(fn (Carbon $m): int => $half($taken->filter(fn (NightCall $c): bool => $this->night($c->created_at) === $night && $c->created_at->copy()->setTimezone(Country::zone())->isSameMonth($m))), $months);
        $back = $calls->whereNotNull('back_at')->map(fn (NightCall $c): float => $c->created_at->diffInMinutes($c->back_at))->median();

        return ['real' => $calls->whereNull('practice_id')->count(), 'practised' => $calls->whereNotNull('practice_id')->count(), 'half' => $taken->isEmpty() ? null : $half($taken), 'back' => $back === null ? null : (int) ceil((float) $back), 'chart' => ['labels' => array_map(fn (Carbon $m): string => $m->format('M'), $months), 'night' => $of(true), 'day' => $of(false)]];
    }

    /** @return array<string, mixed> For the hospital: who has it, and how long it took */
    public function view(NightCall $c, Country $country): array
    {
        $a = $c->alarm;

        return [
            'id' => $c->id, 'real' => $c->practice_id === null, 'at' => $this->time($c->created_at, $country), 'words' => $c->words, 'phone' => $c->phone, 'by' => $c->name, 'taken' => $a->taker?->name, 'takenAfter' => $a->taken_at === null ? null : (int) $c->created_at->diffInMinutes($a->taken_at),
            'back' => $c->back_at === null ? null : (int) $c->created_at->diffInMinutes($c->back_at), 'ended' => $a->ended_at === null ? null : $this->time($a->ended_at, $country), 'lesson' => $a->lesson, 'minutes' => (int) $c->created_at->diffInMinutes($a->ended_at ?? now()),
        ];
    }

    public function open(Centre $centre): ?NightCall
    {
        return NightCall::query()->with('alarm.taker')->where('for_centre_id', $centre->id)->whereNull('practice_id')->whereIn('alarm_id', Alarm::query()->where(['kind' => 'hospital', 'about' => $centre->id])->whereNull('ended_at')->select('id'))->first();
    }

    private function night(Carbon $at): bool
    {
        $hour = $at->copy()->setTimezone(Country::zone())->hour;

        return $hour >= $this->rules->number('nightFrom') || $hour < $this->rules->number('nightUntil');
    }

    private function time(Carbon $at, Country $country): string
    {
        return $at->copy()->setTimezone($country->timezone)->format('Y-m-d H:i');
    }
}
