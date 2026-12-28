<?php

declare(strict_types=1);

namespace App\Plain;

use App\Access\Ability;
use App\Booking\BookingSettings;
use App\Care\CareBook;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Lab\LabResult;
use App\Lab\LabTest;
use App\Lab\LabWork;
use App\Lab\ValueReader;
use App\Patients\Patient;
use App\TestWords\TestWordDesk;
use App\Updates\Updates;
use App\Words\Languages;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Results in plain words: for the doctor, for the list of questions, and for the patient. */
final readonly class PlainReport
{
    private const int WEEKS = 8;

    public function __construct(private PlainRules $rules, private PlainDesk $desk, private TestWordDesk $texts, private Updates $updates) {}

    /**
     * What a patient reads about a test and its values: the ready words that a doctor of the centre chose, else the own words of the centre.
     *
     * @return array{about: string, why: string, key: string, parts: array<string, string>, partKeys: array<string, string>, signed: bool}
     */
    public function wordsOf(string $testId, Centre $centre): array
    {
        $w = PlainTest::query()->where('test_id', $testId)->first() ?? new PlainTest;
        $own = $w->checked_at !== null;
        $open = ($w->text_key !== null || $w->part_keys !== null) && $this->updates->has(TestWordDesk::UPDATE, $centre) ? $this->texts->open() : [];
        $text = $open[(string) $w->text_key] ?? null;
        $keys = array_filter($w->part_keys ?? [], fn (string $k): bool => isset($open[$k]));

        return [
            'about' => $text['about'] ?? ($own ? $w->about : ''), 'why' => $text['why'] ?? '', 'key' => $text['key'] ?? '',
            // A value that is the whole test: the same words once are enough.
            'parts' => [...($own ? $w->parts : []), ...array_map(fn (string $k): string => $k === ($text['key'] ?? '') ? '' : $open[$k]['about'], $keys)], 'partKeys' => $keys,
            // On a test system drafts are shown, and nobody there is a real doctor.
            'signed' => ! Languages::isTest(),
        ];
    }

    /**
     * What waits for this doctor: questions, and results that a patient has not opened.
     *
     * @param  list<string>  $for  Colleagues for whom this doctor stands in
     */
    public function waiting(StaffMember $me, array $for = []): int
    {
        return $this->mine($this->asked(), $me, $for)->count() + $this->mine($this->unopened(), $me, $for)->count();
    }

    /**
     * Read, but nobody has told the patient for days. The own ones, and those of somebody who has left.
     *
     * @param  list<string>  $who
     * @return Builder<LabWork>
     */
    public function notTold(array $who): Builder
    {
        // Not read yet: then it stands in the list for that already.
        return $this->untold()->whereNotNull('seen_at')->where(fn (Builder $q) => $q->whereIn('ordered_by', $who)->orWhereNotIn('ordered_by', StaffMember::query()->where('status', 'active')->select('id')));
    }

    /**
     * The same as on the page of the doctors, for the one list of results.
     *
     * @param  list<string>  $for
     * @return list<array{string, LabWork, Carbon, string, string, bool}> Kind, result, since when, whose it is, words, late
     */
    public function forInbox(StaffMember $me, array $for): array
    {
        $questions = $this->mine($this->asked(), $me, $for)->orderBy('asked_at')->orderBy('id')->limit(100)->get();
        $unopened = $this->mine($this->unopened(), $me, $for)->orderBy('created_at')->orderBy('id')->limit(100)->get();
        $real = ['patient' => fn ($q) => $q->withoutGlobalScope('real')];
        $works = LabWork::query()->with($real)->whereKey($questions->merge($unopened)->pluck('work_id')->unique()->all())->get()->keyBy('id');
        $last = ResultTalk::query()->whereIn('work_id', $questions->pluck('work_id')->all())->where('side', 'patient')->orderBy('id')->get()->keyBy('work_id');
        $out = [];

        foreach ($questions as $l) {
            $since = $l->asked_at ?? $l->created_at;
            $out[] = ['question', $works[$l->work_id], $since, $l->shown_by, (string) $last->get($l->work_id)?->words, $since->lte(now()->subHours($this->rules->answerHours))];
        }

        foreach ($unopened as $l) {
            // Somebody who asks has seen it.
            $l->asked_at !== null || $out[] = ['unopened', $works[$l->work_id], $l->created_at, $l->shown_by, $this->rules->heads[$l->head]['title'], $l->head === 'talk'];
        }

        foreach ($this->notTold([$me->id, ...$for])->with($real)->orderBy('released_at')->orderBy('id')->limit(100)->get() as $w) {
            $out[] = ['tell', $w, $w->released_at ?? $w->came_at, $w->ordered_by, '', $w->flag !== ''];
        }

        return $out;
    }

    /** @return array<string, mixed> Beside one result */
    public function side(LabWork $work, Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $letter = ResultLetter::query()->where('work_id', $work->id)->whereNull('gone_at')->latest()->first();
        $words = $this->wordsOf($work->test_id, $centre);
        $result = LabResult::query()->find($work->released_id);
        $time = fn (?Carbon $at): ?string => $at?->copy()->setTimezone($country->timezone)->format('Y-m-d H:i');

        return [
            'sees' => $this->desk->sees($work), 'about' => trim("{$words['about']} {$words['why']}"), 'valueWords' => (object) $words['parts'], 'phrases' => $this->phrases(), 'may' => $me->may(Ability::ShowResults), 'odd' => $result !== null && $this->desk->isOdd($work, $result),
            'letter' => $letter === null ? null : ['id' => $letter->id, 'head' => $letter->head, 'next' => $letter->next, 'nextOn' => $letter->next_on, 'lang' => $letter->lang, 'voice' => $letter->voice_seconds, 'opened' => $time($letter->opened_at), 'clear' => $time($letter->clear_at), 'asked' => $letter->asked_at !== null, 'called' => $time($letter->called_at)],
            'lines' => $this->lines($work, $country, 'centre'),
        ];
    }

    /** @return array<string, mixed> The page of the doctors */
    public function page(Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $names = StaffMember::query()->pluck('name', 'id');
        $questions = $this->asked()->orderBy('asked_at')->limit(100)->get();
        $unopened = $this->unopened()->orderBy('created_at')->limit(100)->get();
        $works = LabWork::query()->with(['patient' => fn ($q) => $q->withoutGlobalScope('real')])->whereKey($questions->merge($unopened)->pluck('work_id')->unique()->all())->get()->keyBy('id');
        $last = ResultTalk::query()->whereIn('work_id', $questions->pluck('work_id')->all())->where('side', 'patient')->orderBy('id')->get()->keyBy('work_id');
        $row = function (ResultLetter $l, Carbon $since, int $most) use ($names, $works, $last, $country, $me): array {
            $work = $works[$l->work_id];
            $hours = (int) $since->diffInHours(now());

            return ['id' => $work->id, 'patient' => $work->patient->name(), 'patientId' => $work->patient->merged_into ?? $work->patient_id, 'test' => $work->test, 'by' => (string) $names->get($l->shown_by), 'mine' => $l->shown_by === $me->id, 'shown' => $l->created_at->copy()->setTimezone($country->timezone)->format('Y-m-d H:i'), 'head' => $l->head, 'hours' => $hours, 'late' => $hours >= $most, 'words' => $l->asked_at === null ? '' : (string) $last->get($work->id)?->words, 'phone' => $work->patient->phone];
        };
        $untold = $this->untold()->with(['patient' => fn ($q) => $q->withoutGlobalScope('real')])->orderBy('released_at')->limit(100)->get();
        $since = now()->subDays(30);
        $n = ResultLetter::query()->toBase()->where('created_at', '>=', $since)->selectRaw('count(*) as shown, count(opened_at) as opened')->first();
        $middle = ResultTalk::query()->toBase()->where('created_at', '>=', $since)->whereNotNull('waited')->selectRaw('percentile_disc(0.5) within group (order by waited) as minutes')->value('minutes');
        $heads = ResultLetter::query()->toBase()->where('created_at', '>=', $since)->selectRaw('head, count(*) as n')->groupBy('head')->pluck('n', 'head');

        return [
            // The own ones first, and the longest waiting one on top.
            'questions' => array_values($questions->map(fn (ResultLetter $l): array => $row($l, $l->asked_at ?? now(), $this->rules->answerHours))->sortBy(fn (array $r): int => $r['mine'] || $r['late'] ? 0 : 1)->all()),
            'unopened' => array_values($unopened->map(fn (ResultLetter $l): array => $row($l, $l->created_at, 0))->sortBy(fn (array $r): int => $r['head'] === 'talk' ? 0 : 1)->all()),
            // Out for days, and nobody has told the patient.
            'untold' => array_values($untold->map(fn (LabWork $w): array => ['id' => $w->id, 'patient' => $w->patient->name(), 'test' => $w->test, 'by' => (string) $names->get($w->ordered_by), 'mine' => $w->ordered_by === $me->id, 'days' => (int) ($w->released_at ?? now())->diffInDays(now()), 'odd' => $w->flag !== '', 'phone' => $w->patient->phone])->sortBy(fn (array $r): int => $r['odd'] ? 0 : 1)->all()),
            'answerHours' => $this->rules->answerHours, 'tellDays' => $this->rules->tellDays,
            'numbers' => ['untold' => $untold->count(), 'questions' => $questions->count(), 'unopened' => $unopened->count(), 'opened' => $n === null || (int) $n->shown === 0 ? null : (int) floor(100 * (int) $n->opened / (int) $n->shown), 'answer' => $middle === null ? null : (int) ceil((int) $middle / 60)],
            'weeks' => $this->weeks($country),
            'heads' => array_map(fn (string $k): array => ['name' => $this->rules->heads[$k]['title'], 'value' => (int) ($heads[$k] ?? 0)], array_keys($this->rules->heads)),
            'missing' => LabTest::query()->where('active', true)->whereNotNull('parts')->whereNotIn('id', PlainTest::query()->whereNotNull('checked_at')->select('test_id'))->count(),
        ];
    }

    /** @return array<string, mixed> The words about each test */
    public function words(Centre $centre, StaffMember $me): array
    {
        $ready = $this->updates->has(TestWordDesk::UPDATE, $centre) ? $this->texts->open() : null;
        $named = $ready === null ? [] : $this->texts->names();
        $names = StaffMember::query()->pluck('name', 'id');
        $words = PlainTest::query()->get()->keyBy('test_id');

        return [
            'tests' => array_values(LabTest::query()->with('lab')->where('active', true)->whereNotNull('parts')->orderBy('name')->get()->map(function (LabTest $t) use ($words, $names, $ready, $named): array {
                $w = $words->get($t->id);
                $same = fn (string $name): string => isset($ready[$named[mb_strtolower(trim($name))] ?? '']) ? $named[mb_strtolower(trim($name))] : '';

                return ['id' => $t->id, 'name' => $t->name, 'lab' => $t->lab->name, 'parts' => array_map(fn (array $p): array => ['key' => $p['key'], 'name' => $p['name']], $t->parts ?? []), 'about' => (string) $w?->about, 'values' => (object) ($w->parts ?? []), 'textKey' => (string) ($ready[(string) $w?->text_key]['key'] ?? ''), 'partKeys' => (object) array_filter($w->part_keys ?? [], fn (string $k): bool => isset($ready[$k])), 'suggest' => ['test' => $same($t->name), 'parts' => (object) array_filter(array_column(array_map(fn (array $p): array => [$p['key'], $same($p['name'])], $t->parts ?? []), 1, 0))], 'state' => $w === null || $w->about === '' ? 'none' : ($w->checked_at === null ? 'wait' : 'good'), 'mark' => $w === null ? '' : PlainDesk::mark($w), 'by' => (string) $names->get((string) $w?->written_by), 'checked' => (string) $names->get((string) $w?->checked_by)];
            })->all()),
            'phrases' => $this->phrases(), 'may' => ['check' => $me->may(Ability::ShowResults)],
            // Null: the centre does not have them yet.
            'ready' => $ready === null ? null : array_values(array_map(fn (array $x): array => ['key' => $x['key'], 'title' => $x['title'], 'about' => $x['about'], 'why' => $x['why'], 'signed' => $x['state'] === 'signed'], $ready)),
        ];
    }

    /** @return list<array{id: string, title: string, words: string}> */
    public function phrases(): array
    {
        return array_values(PlainPhrase::query()->where('gone', false)->orderBy('title')->limit(60)->get()->map(fn (PlainPhrase $p): array => ['id' => $p->id, 'title' => $p->title, 'words' => $p->words])->all());
    }

    /**
     * What one person sees of this centre. In doubt or being corrected: only that.
     *
     * @return list<array<string, mixed>>
     */
    public function rows(string $link, string $who, Patient $patient, Centre $centre): array
    {
        $country = Country::of($centre->country);
        $works = LabWork::query()->whereIn('patient_id', CareBook::files($patient))->whereNotNull('shown_id')->orderByDesc('shown_at')->limit(60)->get();
        $letters = ResultLetter::query()->whereIn('work_id', $works->pluck('id')->all())->whereNull('gone_at')->get()->keyBy('work_id');
        $phone = self::phone();

        // The next step of an old result is settled when the same test was shown again.
        $newest = $works->groupBy('test_id')->map(fn (Collection $same): ?string => $same->sortByDesc('came_at')->first()?->id);

        return array_values($works->map(fn (LabWork $w): array => $this->row($link, $who, $w, $letters->get($w->id), $centre, $phone, $country, $newest->get($w->test_id) !== $w->id))->all());
    }

    /** @return array<string, mixed> One result, for the patient */
    public function one(string $link, string $who, Patient $patient, LabWork $w, ?ResultLetter $letter, Centre $centre): array
    {
        $country = Country::of($centre->country);
        $old = LabWork::query()->whereIn('patient_id', CareBook::files($patient))->where('test_id', $w->test_id)->whereNotNull('shown_id')->where('came_at', '>', $w->came_at)->exists();
        $row = $this->row($link, $who, $w, $letter, $centre, self::phone(), $country, $old);
        $words = $this->wordsOf($w->test_id, $centre);
        $result = $row['again'] ? null : LabResult::query()->findOrFail($w->shown_id);
        $past = $result === null ? [] : $this->past($patient, $w, $country);

        return [
            ...$row, 'advice' => $row['again'] ? '' : (string) $w->advice, 'by' => (string) StaffMember::query()->whereKey($w->shown_by)->value('name'), 'lang' => $letter->lang ?? 'en', 'voice' => $row['again'] ? null : $letter?->voice_seconds,
            'about' => $words['about'], 'why' => $words['why'], 'ready' => $row['again'] ? null : $this->ready($words, $row['test'], $result->values ?? []), 'clear' => $letter?->clear_at !== null, 'mayAsk' => $letter !== null && ! $row['again'], 'lines' => $this->lines($w, $country, 'patient'),
            'values' => $result === null ? [] : array_map(fn (array $v): array => ['key' => $v['key'], 'name' => $v['name'], 'value' => $v['value'], 'unit' => $v['unit'], 'low' => $v['low'], 'high' => $v['high'], 'about' => $words['parts'][$v['key']] ?? '', 'past' => $past[$v['key'].'|'.$v['unit']] ?? []], $result->values),
        ];
    }

    /**
     * @param  array{key: string, partKeys: array<string, string>, signed: bool}  $words
     * @param  list<array{key: string, name: string}>  $values
     * @return ?array{keys: list<array{key: string, name: string}>, signed: bool} Null: these are words of the centre, and it hears itself what is not clear
     */
    private function ready(array $words, string $test, array $values): ?array
    {
        $names = $words['key'] === '' ? [] : [$words['key'] => $test];

        foreach ($values as $v) {
            isset($words['partKeys'][$v['key']]) && $names += [$words['partKeys'][$v['key']] => $v['name']];
        }

        return $names === [] ? null : ['keys' => array_map(fn (string $k, string $n): array => ['key' => $k, 'name' => $n], array_keys($names), array_values($names)), 'signed' => $words['signed']];
    }

    public static function phone(): ?string
    {
        $phone = BookingSettings::current()->phone;

        return $phone === '' ? null : $phone;
    }

    /** @return array<string, mixed> */
    private function row(string $link, string $who, LabWork $w, ?ResultLetter $letter, Centre $centre, ?string $phone, Country $country, bool $old): array
    {
        $again = $w->doubt || $w->state !== 'out' || $w->shown_id !== $w->released_id;

        return [
            'link' => $link, 'id' => $w->id, 'who' => $who, 'centre' => $centre->name, 'phone' => $phone, 'test' => $w->test, 'day' => $w->shown_at?->copy()->setTimezone($country->timezone)->toDateString(), 'again' => $again,
            'head' => $again ? null : $letter?->head, 'next' => $again || $old ? null : $letter?->next, 'nextOn' => $again || $old ? null : $letter?->next_on, 'fresh' => $letter !== null && $letter->opened_at === null, 'asked' => $letter?->asked_at !== null, 'answered' => $letter?->answered_at !== null,
        ];
    }

    /**
     * The same value in results that this patient was shown before. Another unit is another line.
     *
     * @return array<string, list<array{day: string, value: float}>>
     */
    private function past(Patient $patient, LabWork $w, Country $country): array
    {
        $works = LabWork::query()->whereIn('patient_id', CareBook::files($patient))->where('test_id', $w->test_id)->where('state', 'out')->where('doubt', false)->whereNotNull('shown_id')->whereColumn('shown_id', 'released_id')->where('came_at', '<=', $w->came_at)->orderByDesc('came_at')->limit($this->rules->points)->get();
        $results = LabResult::query()->whereKey($works->pluck('shown_id')->all())->get()->keyBy('id');
        $found = [];

        foreach ($works->reverse() as $o) {
            foreach ($results[(string) $o->shown_id]->values ?? [] as $v) {
                // "Less than 0.1" is no point on a line.
                $number = str_starts_with($v['value'], '<') || str_starts_with($v['value'], '>') || $v['kind'] !== 'number' ? null : ValueReader::number($v['value']);
                $number === null || $found[$v['key'].'|'.$v['unit']][] = ['day' => $o->came_at->copy()->setTimezone($country->timezone)->toDateString(), 'value' => $number];
            }
        }

        return $found;
    }

    /**
     * @param  'patient'|'centre'  $for
     * @return list<array{id: int, mine: bool, words: string, name: string, at: string, phone: bool}>
     */
    private function lines(LabWork $work, Country $country, string $for): array
    {
        return array_values(ResultTalk::query()->where('work_id', $work->id)->orderBy('id')->get()->map(fn (ResultTalk $t): array => ['id' => $t->id, 'mine' => $t->side === $for, 'words' => $t->words, 'name' => $t->name, 'at' => $t->created_at->copy()->setTimezone($country->timezone)->format('Y-m-d H:i'), 'phone' => $t->way === 'phone'])->all());
    }

    /** @return Builder<ResultLetter> Also of a result that was taken back: the patient still waits */
    private function asked(): Builder
    {
        return ResultLetter::query()->whereNotNull('asked_at');
    }

    /** @return Builder<ResultLetter> */
    private function unopened(): Builder
    {
        return ResultLetter::query()->whereNull('opened_at')->whereNull('called_at')->whereNull('gone_at')
            ->where(fn (Builder $q) => $q->where('created_at', '<=', now()->subDays($this->rules->openDays))->orWhere(fn (Builder $q) => $q->where('head', 'talk')->where('created_at', '<=', now()->subDays($this->rules->openDaysTalk))));
    }

    /** @return Builder<LabWork> */
    private function untold(): Builder
    {
        return LabWork::query()->whereNull('shown_at')->whereNull('told_at')->where('state', 'out')->where('doubt', false)->whereBetween('released_at', [now()->subDays($this->rules->tellUntil), now()->subDays($this->rules->tellDays)]);
    }

    /**
     * The own ones, and those of others that have waited too long or whose doctor has left.
     *
     * @param  Builder<ResultLetter>  $query
     * @param  list<string>  $for
     * @return Builder<ResultLetter>
     */
    private function mine(Builder $query, StaffMember $me, array $for = []): Builder
    {
        return $query->where(fn (Builder $q) => $q->whereIn('shown_by', [$me->id, ...$for])->orWhere('asked_at', '<=', now()->subHours($this->rules->answerHours))->orWhereNotIn('shown_by', StaffMember::query()->where('status', 'active')->select('id')));
    }

    /** @return array{labels: list<string>, shown: list<int>, opened: list<int>} */
    private function weeks(Country $country): array
    {
        $from = Carbon::now($country->timezone)->startOfWeek()->subWeeks(self::WEEKS - 1);
        $rows = DB::table('result_letters')->where('created_at', '>=', $from->copy()->utc())->selectRaw("date_trunc('week', created_at at time zone ?)::date as week, count(*) as shown, count(opened_at) as opened", [$country->timezone])->groupByRaw('1')->get()->keyBy('week');
        $weeks = array_map(fn (int $i): Carbon => $from->copy()->addWeeks($i), range(0, self::WEEKS - 1));

        return ['labels' => array_map(fn (Carbon $w): string => $w->format('j M'), $weeks), 'shown' => array_map(fn (Carbon $w): int => (int) ($rows->get($w->toDateString())->shown ?? 0), $weeks), 'opened' => array_map(fn (Carbon $w): int => (int) ($rows->get($w->toDateString())->opened ?? 0), $weeks)];
    }
}
