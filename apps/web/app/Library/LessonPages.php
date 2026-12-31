<?php

declare(strict_types=1);

namespace App\Library;

use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Identity\HqMember;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Starter sets for a centre, and the report of HQ. Topics and settings are counted, never centres. */
final readonly class LessonPages
{
    private const int MONTHS = 6;

    public function __construct(private LessonRules $rules, private Lessons $lessons, private StarterSets $sets, private Library $library, private LibraryKinds $kinds, private Choices $choices) {}

    /** @return ?array<string, mixed> What the page of the library shows more */
    public function shelf(Centre $centre, StaffMember $me): ?array
    {
        if (! $this->lessons->on($centre)) {
            return null;
        }

        $kinds = $this->kinds->of($centre, $me);
        $sets = $this->sets->offered($centre);
        $items = $this->library->offered($centre)->whereKey($sets->flatMap(fn (StarterSet $s): array => $s->items)->unique()->all())->get()->keyBy('id');
        $have = DB::table('library_uses')->where('for_centre_id', $centre->id)->pluck('item_id')->flip();
        $row = fn (LibraryItem $i): array => ['id' => $i->id, 'kind' => $i->kind, 'title' => $i->title, 'have' => $have->has($i->id), 'may' => in_array($i->kind, $kinds, true) && $i->from_centre_id !== $centre->id];

        return [...$this->words(), 'sets' => array_values($sets->map(fn (StarterSet $s): array => ['id' => $s->id, 'title' => $s->title, 'about' => $s->about, 'items' => array_values(array_map($row, array_filter(array_map(fn (string $id): ?LibraryItem => $items->get($id), $s->items))))])->filter(fn (array $s): bool => array_any($s['items'], fn (array $i): bool => $i['may'] && ! $i['have']))->all())];
    }

    /** @return array{topics: array<string, array{title: string, care: bool}>, known: array<string, string>, weeks: list<int>} */
    public function words(): array
    {
        return ['topics' => $this->rules->topics, 'known' => $this->rules->known, 'weeks' => $this->rules->weeks];
    }

    /** @return array<string, mixed> */
    public function hq(string $country, HqMember $me): array
    {
        $zone = Country::zone();
        $out = LibraryItem::query()->where('country', $country)->whereNotNull('out_at')->whereNull('off_at')->orderBy('title')->get();
        $told = LibraryItem::query()->where(['country' => $country, 'kind' => 'lesson'])->get();
        $uses = DB::table('library_uses')->whereIn('item_id', $told->modelKeys())->get();
        $day = fn (?Carbon $at): ?string => $at?->copy()->setTimezone($zone)->toDateString();
        $months = array_map(fn (int $i): Carbon => now($zone)->startOfMonth()->subMonthsNoOverflow($i), range(self::MONTHS - 1, 0));
        $per = function (Collection $days) use ($months, $zone): array {
            $n = $days->countBy(fn (mixed $at): string => Carbon::parse((string) $at)->setTimezone($zone)->format('Y-m'));

            return array_map(fn (Carbon $m): int => (int) $n->get($m->format('Y-m'), 0), $months);
        };
        $topics = array_map(function (string $key, array $t) use ($told, $uses): array {
            $mine = $told->filter(fn (LibraryItem $i): bool => ($i->body['topic'] ?? '') === $key);
            $on = $mine->filter(fn (LibraryItem $i): bool => $i->state() === 'out');
            $said = $uses->whereIn('item_id', $mine->modelKeys());
            $answers = $said->whereNotNull('says')->count();

            return ['key' => $key, 'title' => $t['title'], 'out' => $on->count(), 'counted' => $on->filter(fn (LibraryItem $i): bool => ($i->body['known'] ?? '') === 'counted')->count(), 'waits' => $mine->filter(fn (LibraryItem $i): bool => in_array($i->state(), ['waits', 'doctor'], true))->count(),
                'tried' => $said->count() >= Library::LEAST ? $said->count() : null, 'answers' => $answers >= Library::LEAST ? $answers : null, 'yes' => $answers >= Library::LEAST ? $said->where('says', 'yes')->count() : 0];
        }, array_keys($this->rules->topics), $this->rules->topics);
        $taken = DB::table('starter_set_uses')->groupBy('set_id')->selectRaw('set_id, count(*) as n')->pluck('n', 'set_id');
        $titles = LibraryItem::query()->pluck('title', 'id');
        $live = $out->pluck('id')->flip();

        return [
            'least' => Library::LEAST, 'most' => StarterSets::MOST, 'country' => $country, 'countries' => array_values(array_map(fn (Country $c): array => ['code' => $c->code, 'title' => $c->title], array_filter(Country::all(), fn (Country $c): bool => $c->code === $country || Centre::query()->where('country', $c->code)->exists()))),
            'today' => now($zone)->toDateString(), 'topics' => $topics,
            'items' => array_values($out->whereIn('kind', StarterSets::KINDS)->map(fn (LibraryItem $i): array => ['id' => $i->id, 'kind' => $i->kind, 'title' => $i->title])->all()),
            'sets' => array_values(StarterSet::query()->where('country', $country)->latest()->latest('id')->limit(50)->get()->map(fn (StarterSet $s): array => ['id' => $s->id, 'title' => $s->title, 'about' => $s->about, 'packages' => $s->packages,
                'items' => array_map(fn (string $id): array => ['title' => (string) $titles->get($id), 'there' => $live->has($id)], $s->items), 'state' => $s->off_at !== null ? 'off' : ($s->yes_at === null ? 'asks' : 'out'), 'by' => $s->made_by, 'yes' => $s->yes_by, 'on' => (string) $day($s->created_at), 'mine' => $s->made_id === $me->id, 'why' => $s->off_why, 'taken' => (int) $taken->get($s->id, 0)])->all()),
            'choices' => $this->choices->hq($country), 'counted' => ($c = $this->choices->counted()) === null ? null : $day(Carbon::parse($c)),
            'months' => ['labels' => array_map(fn (Carbon $m): string => $m->format('M'), $months), 'told' => $per($told->map(fn (LibraryItem $i): Carbon => $i->created_at)), 'tried' => $per($uses->pluck('taken_at'))],
        ];
    }
}
