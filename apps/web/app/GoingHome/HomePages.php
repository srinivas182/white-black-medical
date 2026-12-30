<?php

declare(strict_types=1);

namespace App\GoingHome;

use App\Access\Ability;
use App\BeforeOperation\BeforeRules;
use App\Booking\CareLink;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Specialists\SpecialistBook;
use App\StayMedicines\MedicineList;
use App\StayMedicines\MedicinePages;
use App\StayMedicines\OrderDesk;
use App\Wards\Bed;
use App\Wards\BedTime;
use App\Wards\MyStays;
use App\Wards\Stay;
use App\Wards\Ward;
use App\Wards\WardGate;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * For the hospital: who goes home, what is still open, one page, and the sheets.
 *
 * @phpstan-import-type Line from HomeText
 *
 * @phpstan-type State array{signed: bool, right: int, again: int, waits: int, asks: int, given: bool, read: ?string, medicines: bool}
 */
final readonly class HomePages
{
    public function __construct(private HomeRules $rules, private BeforeRules $languages, private SpecialistBook $people, private WardGate $gate, private MedicinePages $medicines, private OrderDesk $orders) {}

    /** For the menu: people with a question that nobody has answered. */
    public function waiting(): int
    {
        $lines = HomeTold::query()->whereIn('kind', ['ask', 'reply'])->orderBy('id')->get()->toBase();
        $open = $this->open($lines)->pluck('paper_id')->unique();

        return HomePaper::query()->whereKey($open->all())->whereIn('stay_id', $this->goers()->select('id'))->distinct()->count('stay_id');
    }

    /** @return array<string, mixed> */
    public function board(Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $today = $country->today();
        $from = $today->copy()->subDays($this->rules->number('boardDays') - 1);
        $begins = Carbon::parse($from->toDateString(), $country->timezone)->utc();
        $lines = HomeTold::query()->whereIn('kind', ['ask', 'reply'])->orderBy('id')->get()->toBase();
        $asking = HomePaper::query()->whereKey($this->open($lines)->pluck('paper_id')->unique()->all())->pluck('stay_id')->all();
        // Everybody who left in these days, whoever is still here, and whoever has a question.
        $stays = $this->goers()->with(['patient' => fn ($q) => $q->withoutGlobalScope('real')])->where(fn ($q) => $q->where('state', 'in')->orWhere('ended_at', '>=', $begins)->orWhereIn('id', $asking))->orderBy('in_at')->orderBy('id')->get()->toBase();
        $wards = $this->wards($stays);
        $stays = $stays->filter(fn (Stay $s): bool => $this->gate->shows($centre, $me, $wards[$s->id]));
        $papers = HomePaper::query()->whereIn('stay_id', $stays->pluck('id'))->orderBy('created_at')->orderBy('id')->get()->toBase()->groupBy('stay_id');
        $told = HomeTold::query()->whereIn('paper_id', $papers->flatten()->pluck('id'))->orderBy('id')->get()->toBase()->groupBy('paper_id');
        $places = $this->places($stays);
        $inApp = $this->inApp(array_values($stays->pluck('patient_id')->map(strval(...))->all()));
        $lists = $this->orders->on($centre) ? MedicineList::query()->whereIn('stay_id', $stays->pluck('id'))->whereNull('off_at')->pluck('stay_id')->flip()->toBase() : new Collection;
        $rows = [];
        $left = [];
        $tomorrow = $today->copy()->addDay()->toDateString();

        foreach ($stays as $s) {
            $mine = $papers->get($s->id) ?? new Collection;
            $said = $mine->flatMap(fn (HomePaper $p): Collection => $told->get($p->id) ?? new Collection)->sortBy('id')->values();
            $state = $this->state($mine, $said, $lists->has($s->id));
            $draft = $mine->contains(fn (HomePaper $p): bool => $p->off_at === null && $p->signed_at === null);
            $gone = $s->ended_at?->copy()->setTimezone($country->timezone)->toDateString();
            $gone === null || $gone < $from->toDateString() || $left[] = ['day' => $gone, 'kind' => $state['signed'] ? ($state['right'] === count($this->rules->topics) ? 'back' : 'paper') : 'without'];
            $soon = $s->state === 'in' ? $s->ready_at !== null || ($s->likely_on !== null && $s->likely_on <= $tomorrow) || $state['signed'] || $draft : ! $state['signed'] || $state['asks'] > 0;

            if ($soon) {
                $rows[] = ['id' => $s->id, 'name' => $s->patient->name(), 'number' => $s->patient->file_number, 'place' => $places[$s->id] ?? '', 'inside' => $s->state === 'in', 'may' => $s->state === 'in' && $s->ready_at !== null, 'likely' => $s->state === 'in' ? $s->likely_on : null, 'gone' => $gone, 'draft' => $draft, 'paper' => $state['signed'], 'inApp' => $inApp->has($s->patient_id), ...$state];
            }
        }

        $days = array_map(fn (int $n): Carbon => $from->copy()->addDays($n), range(0, $this->rules->number('boardDays') - 1));
        $on = fn (string $kind): array => array_map(fn (Carbon $d): int => count(array_filter($left, fn (array $l): bool => $l['day'] === $d->toDateString() && $l['kind'] === $kind)), $days);

        return ['rows' => $rows, 'today' => $today->toDateString(), 'sheets' => HomeSheet::query()->whereNotNull('signed_at')->whereNull('off_at')->count(), 'mayWrite' => $me->may(Ability::WriteHomePages),
            'chart' => ['labels' => array_map(fn (Carbon $d): string => $d->format('j M'), $days), 'back' => $on('back'), 'paper' => $on('paper'), 'without' => $on('without')]];
    }

    /** @return array<string, mixed> */
    public function file(string $id, Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $stay = Stay::query()->with('patient')->findOrFail($id);
        abort_unless(HomeDesk::goes($stay) && $this->gate->shut($centre, $me, 'stay', $stay->id) === null, 404);
        $this->people->read('gohome', $stay->patient, $me);
        $papers = HomePaper::query()->where('stay_id', $stay->id)->orderBy('created_at')->orderBy('id')->get()->toBase();
        $signed = $papers->first(fn (HomePaper $p): bool => $p->signed_at !== null && $p->off_at === null);
        $draft = $papers->first(fn (HomePaper $p): bool => $p->signed_at === null && $p->off_at === null);
        $lines = HomeDesk::lines(...$papers->pluck('id')->map(strval(...))->all());
        $list = $this->list($stay, $centre, $country);

        return [
            'stay' => $stay->id, 'patient' => $this->people->who($stay->patient), 'place' => $this->places(new Collection([$stay]))[$stay->id] ?? '', 'inside' => $stay->state === 'in', 'may' => $stay->ready_at !== null, 'gone' => $stay->ended_at === null ? null : $this->time($stay->ended_at, $country), 'inApp' => $this->inApp([$stay->patient_id])->isNotEmpty(),
            'me' => $me->id, 'today' => $country->today()->toDateString(), 'can' => $this->can($me),
            'sheets' => array_values(HomeSheet::query()->whereNotNull('signed_at')->whereNull('off_at')->orderBy('name')->get()->map(fn (HomeSheet $s): array => ['id' => $s->id, 'name' => $s->name, 'lines' => $s->lines])->all()),
            'paper' => $signed === null ? null : $this->paper($signed, $country), 'draft' => $draft === null ? null : $this->paper($draft, $country), 'medicines' => $list,
            'state' => $this->state($papers, $lines, $list !== null), 'said' => (object) ($signed === null ? [] : $this->said($lines->where('paper_id', $signed->id), $country)), 'asks' => $this->asks($lines, $country),
            'steps' => array_values($lines->reverse()->map(fn (HomeTold $l): array => ['id' => $l->id, 'kind' => $l->kind, 'topic' => $l->body['topic'] ?? null, 'words' => (string) ($l->body['words'] ?? ''), 'right' => $l->body['right'] ?? null, 'lang' => isset($l->body['lang']) ? $this->languages->languages[$l->body['lang']] : null, 'by' => $l->by, 'at' => $this->time($l->created_at, $country), 'old' => $l->paper_id !== $signed?->id])->all()),
        ];
    }

    /** @return array<string, mixed> */
    public function sheets(Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $names = StaffMember::query()->pluck('name', 'id');

        return ['me' => $me->id, 'can' => $this->can($me), 'sheets' => array_values(HomeSheet::query()->whereNull('off_at')->orderByRaw('signed_at is null desc')->orderBy('name')->get()->map(fn (HomeSheet $s): array => [
            'id' => $s->id, 'name' => $s->name, 'lines' => $s->lines, 'by' => (string) $names->get($s->made_by), 'byId' => $s->made_by, 'at' => $this->time($s->created_at, $country), 'replaces' => $s->replaces_id !== null,
            'signed' => $s->signed_at === null ? null : ['by' => (string) $names->get($s->signed_by), 'at' => $this->time($s->signed_at, $country)], 'words' => $this->words(HomeWords::query()->where('sheet_id', $s->id), $country)])->all())];
    }

    /**
     * Every language in which the whole page can be read. Half a page in the own language is worse than none.
     *
     * @return array<string, array<string, string>>
     */
    public function texts(HomePaper $p): array
    {
        $english = HomeText::english($p->lines, $this->rules->kinds);
        $out = ['en' => $english];

        foreach ($this->checked($p) as $lang => $bodies) {
            $words = HomeText::cover($english, $bodies);

            if (count($words) === count($english)) {
                $out[$lang] = $words;
            }
        }

        return $out;
    }

    /** @return list<string> Lines that the compared words of the sheet do not cover. Somebody has to write them for this page */
    public function missing(HomePaper $p, string $lang): array
    {
        $english = HomeText::english($p->lines, $this->rules->kinds);

        return array_keys(array_diff_key($english, HomeText::cover($english, $this->checked($p, false)[$lang] ?? [])));
    }

    /**
     * @param  Collection<int, HomeTold>  $lines
     * @return array<string, array{words: string, by: string, at: string, right: ?bool, heard: ?string}>
     */
    public function said(Collection $lines, Country $country): array
    {
        $out = [];

        foreach (array_keys($this->rules->topics) as $topic) {
            $of = $lines->whereIn('kind', ['said', 'heard'])->filter(fn (HomeTold $l): bool => $l->body['topic'] === $topic);
            $last = $of->last();

            if ($last !== null) {
                $heard = $last->kind === 'heard';
                $out[$topic] = ['words' => (string) $last->body['words'], 'by' => $heard ? (string) $last->body['who'] : $last->by, 'at' => $this->time($last->created_at, $country), 'right' => $heard ? (bool) $last->body['right'] : null, 'heard' => $heard ? $last->by : null];
            }
        }

        return $out;
    }

    /**
     * @param  Collection<int, HomeTold>  $lines
     * @return list<array<string, mixed>>
     */
    public function asks(Collection $lines, Country $country): array
    {
        $replies = $lines->where('kind', 'reply')->keyBy(fn (HomeTold $l): int => (int) $l->body['of']);

        return array_values($lines->where('kind', 'ask')->map(fn (HomeTold $l): array => ['id' => $l->id, 'words' => (string) $l->body['words'], 'by' => $l->by, 'at' => $this->time($l->created_at, $country), 'reply' => ($r = $replies->get($l->id)) === null ? null : ['words' => $r->body['words'], 'by' => $r->by, 'at' => $this->time($r->created_at, $country)]])->all());
    }

    /** @return ?array{at: string, by: string, old: bool, lines: list<array{state: string, name: string, how: string, for: string}>} Only a list for home, released by a person */
    public function list(Stay $stay, Centre $centre, Country $country): ?array
    {
        $l = $this->orders->on($centre) ? $this->medicines->list($stay, $this->medicines->names(), $country) : null;

        return $l === null || $l['kind'] !== 'home' ? null : ['at' => $l['at'], 'by' => $l['by'], 'old' => $l['old'], 'lines' => $l['lines']];
    }

    /**
     * @param  list<mixed>  $patients
     * @return Collection<array-key, int>
     */
    public function inApp(array $patients): Collection
    {
        return CareLink::query()->with('person')->whereIn('patient_id', $patients)->where('sees_all', true)->get()->filter(MyStays::sees(...))->pluck('patient_id')->flip()->toBase();
    }

    public function time(Carbon $at, Country $country): string
    {
        return $at->copy()->setTimezone($country->timezone)->format('Y-m-d H:i');
    }

    public function language(string $lang): string
    {
        return $this->languages->languages[$lang];
    }

    /**
     * Only what was said about the page that counts. Questions wait also when there is a new page.
     *
     * @param  Collection<int, HomePaper>  $papers
     * @param  Collection<int, HomeTold>  $lines
     * @return State
     */
    private function state(Collection $papers, Collection $lines, bool $medicines): array
    {
        $signed = $papers->first(fn (HomePaper $p): bool => $p->signed_at !== null && $p->off_at === null);
        $now = $signed === null ? new Collection : $lines->where('paper_id', $signed->id);
        $topics = array_map(fn (string $t): ?HomeTold => $now->whereIn('kind', ['said', 'heard'])->last(fn (HomeTold $l): bool => $l->body['topic'] === $t), array_keys($this->rules->topics));
        $count = fn (bool $right): int => count(array_filter($topics, fn (?HomeTold $l): bool => $l?->kind === 'heard' && $l->body['right'] === $right));
        $read = $now->where('kind', 'read')->last();

        return ['signed' => $signed !== null, 'right' => $count(true), 'again' => $count(false), 'waits' => count(array_filter($topics, fn (?HomeTold $l): bool => $l?->kind === 'said')), 'asks' => $this->open($lines)->count(), 'given' => $now->contains(fn (HomeTold $l): bool => $l->kind === 'given'), 'read' => $read === null ? null : $this->language((string) $read->body['lang']), 'medicines' => $medicines];
    }

    /**
     * @param  Collection<int, HomeTold>  $lines
     * @return Collection<int, HomeTold>
     */
    private function open(Collection $lines): Collection
    {
        $replied = $lines->where('kind', 'reply')->map(fn (HomeTold $l): int => (int) $l->body['of'])->flip();

        return $lines->where('kind', 'ask')->reject(fn (HomeTold $l): bool => $replied->has($l->id));
    }

    /** @return array<string, mixed> */
    private function paper(HomePaper $p, Country $country): array
    {
        $texts = $this->texts($p);
        $others = array_diff(array_keys($this->languages->languages), ['en']);

        return [
            'id' => $p->id, 'sheet' => $p->sheet_id, 'lines' => $p->lines, 'asksUntil' => $p->asks_until, 'by' => $this->name($p->made_by), 'byId' => $p->made_by, 'at' => $this->time($p->created_at, $country), 'signed' => $p->signed_at === null ? null : ['by' => $this->name((string) $p->signed_by), 'at' => $this->time($p->signed_at, $country)],
            'words' => $this->words(HomeWords::query()->where('paper_id', $p->id), $country), 'missing' => array_combine($others, array_map(fn (string $l): array => $this->missing($p, $l), $others)),
            'langs' => array_map(fn (string $l): array => ['key' => $l, 'title' => $this->language($l)], array_keys($texts)), 'texts' => $texts,
        ];
    }

    private function name(string $id): string
    {
        return (string) StaffMember::query()->find($id)?->name;
    }

    /**
     * Words of the sheet first, words of this page on top.
     *
     * @return array<string, list<array{en: array<string, string>, words: array<string, string>}>>
     */
    private function checked(HomePaper $p, bool $own = true): array
    {
        $out = [];

        foreach (['sheet_id' => $p->sheet_id, 'paper_id' => $own ? $p->id : null] as $column => $of) {
            foreach ($of === null ? [] : HomeWords::query()->where($column, $of)->whereNotNull('checked_at')->whereNull('off_at')->orderBy('lang')->get() as $w) {
                $out[$w->lang][] = $w->body;
            }
        }

        return $out;
    }

    /**
     * @param  Builder<HomeWords>  $query
     * @return list<array<string, mixed>>
     */
    private function words(Builder $query, Country $country): array
    {
        return array_values($query->whereNull('off_at')->orderBy('lang')->orderByRaw('checked_at is null')->orderBy('created_at')->get()->map(fn (HomeWords $w): array => ['id' => $w->id, 'lang' => $w->lang, 'title' => $this->language($w->lang), 'body' => $w->body['words'], 'by' => $this->name($w->made_by), 'byId' => $w->made_by, 'checked' => $w->checked_at === null ? null : ['by' => $this->name((string) $w->checked_by), 'at' => $this->time($w->checked_at, $country)]])->all());
    }

    /** @return array{write: bool, sign: bool, compare: bool} */
    private function can(StaffMember $me): array
    {
        return ['write' => $me->may(Ability::WriteHomePages), 'sign' => $me->may(Ability::SignHomePages), 'compare' => $me->may(Ability::SeeHomePages)];
    }

    /** @return Builder<Stay> */
    private function goers(): Builder
    {
        return Stay::query()->where(fn ($q) => $q->where('state', 'in')->orWhere(fn ($r) => $r->where('state', 'gone')->whereNotIn('way', ['died', 'mistake'])));
    }

    /**
     * @param  Collection<int, Stay>  $stays
     * @return array<string, ?string>
     */
    private function wards(Collection $stays): array
    {
        $beds = Bed::query()->pluck('ward_id', 'id');
        $now = BedTime::query()->whereNull('until_at')->whereIn('stay_id', $stays->pluck('id'))->pluck('bed_id', 'stay_id');

        return $stays->mapWithKeys(fn (Stay $s): array => [$s->id => $now->has($s->id) ? (string) $beds->get((string) $now->get($s->id)) : $s->ward_id])->all();
    }

    /**
     * @param  Collection<int, Stay>  $stays
     * @return array<string, string>
     */
    private function places(Collection $stays): array
    {
        $names = Ward::query()->pluck('name', 'id');
        $beds = Bed::query()->pluck('name', 'id');
        $now = BedTime::query()->whereNull('until_at')->whereIn('stay_id', $stays->pluck('id'))->pluck('bed_id', 'stay_id');
        $wards = $this->wards($stays);

        return $stays->mapWithKeys(fn (Stay $s): array => [$s->id => implode(', ', array_filter([(string) $names->get((string) $wards[$s->id]), $now->has($s->id) ? "bed {$beds->get((string) $now->get($s->id))}" : '']))])->all();
    }
}
