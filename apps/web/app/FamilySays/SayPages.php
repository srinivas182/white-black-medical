<?php

declare(strict_types=1);

namespace App\FamilySays;

use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Support\HelpRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** What families say, for the centre. */
final readonly class SayPages
{
    public function __construct(private SayRules $rules) {}

    /** For the menu: nobody has looked. */
    public function waiting(): int
    {
        return FamilySay::query()->whereNotIn('id', FamilySayLine::query()->select('say_id'))->count();
    }

    /** @return array<string, mixed> */
    public function board(Centre $centre): array
    {
        $country = Country::of($centre->country);
        $answered = FamilySayLine::query()->where('kind', 'answer')->select('say_id');
        // Everything that waits, however old, and the last weeks.
        $says = FamilySay::query()->with('lines')->where(fn ($q) => $q->where('created_at', '>=', now()->subDays($this->rules->number('boardDays')))->orWhereNotIn('id', $answered))->orderByDesc('created_at')->orderBy('id')->limit($this->rules->number('most'))->get()->toBase();
        $names = StaffMember::query()->pluck('name', 'id');
        $help = HelpRequest::query()->where('for_centre_id', $centre->id)->whereIn('id', $says->flatMap(fn (FamilySay $s): Collection => $s->lines->pluck('help_id'))->filter()->unique())->get()->keyBy('id');
        $time = fn (Carbon $at): string => $at->copy()->setTimezone($country->timezone)->format('Y-m-d H:i');
        $first = $country->today()->startOfWeek()->subWeeks($this->rules->number('weeks') - 1);
        $weeks = array_map(fn (int $n): string => $first->copy()->addWeeks($n)->toDateString(), range(0, $this->rules->number('weeks') - 1));
        $of = $says->groupBy(fn (FamilySay $s): string => $s->created_at->copy()->setTimezone($country->timezone)->startOfWeek()->toDateString().'/'.$s->hard);
        $count = fn (int $hard): array => array_map(fn (string $w): int => $of->get("{$w}/{$hard}")?->count() ?? 0, $weeks);

        return [
            'rows' => array_values($says->map(function (FamilySay $s) use ($names, $help, $time): array {
                return ['id' => $s->id, 'about' => $s->about, 'hard' => $s->hard, 'words' => $s->words, 'name' => $s->name, 'wrote' => $s->made_by === null ? null : (string) $names->get($s->made_by), 'at' => $time($s->created_at), 'hours' => (int) $s->created_at->diffInHours(now()), 'state' => $s->state(),
                    'lines' => array_values($s->lines->map(fn (FamilySayLine $l): array => ['id' => $l->id, 'kind' => $l->kind, 'words' => $l->words, 'by' => (string) $names->get($l->made_by), 'at' => $time($l->created_at), 'help' => ($h = $help->get((string) $l->help_id)) === null ? null : ['id' => $h->id, 'number' => (string) $h->number, 'done' => $h->stage === 'done', 'answered' => $h->stage !== 'open']])->all())];
            })->all()),
            'chart' => ['labels' => array_map(fn (string $w): string => Carbon::parse($w)->format('j M'), $weeks), 'easy' => $count(1), 'little' => $count(2), 'very' => $count(3)],
        ];
    }
}
