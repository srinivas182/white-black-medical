<?php

declare(strict_types=1);

namespace App\BeforeOperation;

use App\Booking\CareLink;
use App\Booking\LinkedFiles;
use App\Centres\Centre;
use App\Country\Country;
use App\Identity\Account;
use App\Look\Looks;
use App\Privacy\AccountEvents;
use App\Theatre\MyYes;
use App\Wards\MyStays;
use App\Wards\StayPlan;
use Illuminate\Support\Collection;

/** What a patient reads and answers at home before an operation, for the website and the app. Only for yourself and your young children. */
final readonly class MyOperation
{
    public function __construct(private LinkedFiles $files, private BeforeDesk $desk, private BeforePages $pages, private BeforeRules $rules, private Looks $looks, private AccountEvents $events) {}

    /** @return array{rows: list<array<string, mixed>>} */
    public function page(Account $account): array
    {
        $rows = [];

        foreach ($this->links($account) as $link) {
            array_push($rows, ...($this->files->inside($link, fn (Centre $centre): array => $this->desk->on($centre) ? array_map(fn (Operation $o): array => $this->row($o, $centre, $link), $this->of($link, $centre)) : []) ?? []));
        }

        usort($rows, fn (array $a, array $b): int => [$a['day'], $a['id']] <=> [$b['day'], $b['id']]);

        return ['rows' => $rows];
    }

    /** @return ?int How many have something open. Null: no operation is planned */
    public function waits(Account $account): ?int
    {
        $rows = $this->page($account)['rows'];

        return $rows === [] ? null : count(array_filter($rows, fn (array $r): bool => ! $r['ready'] && ! $r['no']));
    }

    /**
     * @param  'answers'|'times'|'read'|'ask'|'no'|'again'  $kind
     * @param  array<string, mixed>  $body
     */
    public function say(Account $account, string $linkId, string $id, string $sheet, string $kind, array $body, string $key): void
    {
        $link = CareLink::mine($account, $linkId);
        abort_unless(MyStays::sees($link), 404);
        $centre = $this->files->inside($link, function (Centre $centre) use ($account, $link, $id, $sheet, $kind, $body, $key): string {
            abort_unless($this->desk->on($centre) && Operation::query()->whereKey($id)->whereIn('plan_id', StayPlan::query()->where('patient_id', $link->patient_id)->select('id'))->exists(), 404);

            if ($kind === 'read') {
                // Only words that this patient could really see.
                abort_unless($body['lang'] === 'en' || $this->checked($sheet)->has((string) $body['lang']), 404);
            }

            $me = $account->people()->where('relation', 'self')->first();
            $name = $me === null ? 'The account of the patient' : "{$me->first_name} {$me->last_name}";
            $this->desk->say($id, $sheet, $kind, $body, $link->person->relation === 'self' ? $name : "{$name}, for {$link->person->first_name}", $key);

            return $this->looks->of($centre)->name();
        }) ?? abort(404);
        in_array($kind, ['answers', 'no', 'again'], true) && $this->events->add($account, "operation_{$kind}", ['centre' => $centre]);
    }

    /** @return list<array<string, mixed>> For "download my data" */
    public function export(Account $account): array
    {
        return array_map(function (array $r): array {
            $en = $r['texts']['en'];

            return ['person' => $r['who'], 'centre' => $r['centre'], 'day' => $r['day'], 'begins' => $r['at'], 'what' => $en['name'], 'words_of_the_hospital' => array_values($en['parts']), 'nothing_more_after' => array_map(fn (array $s): array => ['what' => $en['stops'][$s['key']], 'until' => $s['until']], $r['stops']),
                'answers' => $r['said'] === null ? [] : array_map(fn (array $q): array => ['question' => $en['questions'][$q['key']], 'answer' => $r['said']['answers'][$q['key']]], $r['questions']), 'read' => $r['read'], 'questions' => array_map(fn (array $a): array => array_diff_key($a, ['id' => 0]), $r['asks']), 'does_not_want_it' => $r['no']];
        }, $this->page($account)['rows']);
    }

    /** @return array<string, mixed> */
    private function row(Operation $o, Centre $centre, CareLink $link): array
    {
        $country = Country::of($centre->country);
        $plan = StayPlan::query()->findOrFail($o->plan_id);
        $sheet = OperationSheet::query()->findOrFail($o->sheet_id);
        $lines = BeforeDesk::lines($o);
        $state = $this->pages->state($o, $sheet, $lines);
        $said = $lines->where('kind', 'answers')->last();
        $replies = $lines->where('kind', 'reply')->keyBy(fn (OperationLine $l): int => (int) $l->body['of']);
        $texts = ['en' => ['name' => $sheet->name, 'parts' => collect($sheet->body['parts'])->keyBy('key')->map(fn (array $p): array => ['title' => $p['title'], 'words' => $p['words']])->all(), 'questions' => array_column($sheet->body['questions'], 'words', 'key'), 'stops' => array_column($sheet->body['stops'], 'words', 'key')]];

        foreach ($this->checked($sheet->id) as $lang => $w) {
            $texts[(string) $lang] = $w->body;
        }

        return [
            'id' => $o->id, 'link' => $link->id, 'who' => $link->person->first_name, 'self' => $link->person->relation === 'self', 'centre' => $this->looks->of($centre)->name(), 'sheet' => $sheet->id, 'day' => $plan->day, 'at' => $this->pages->time($o->at, $country), 'stamp' => $o->at?->getTimestamp(), 'now' => now()->getTimestamp(),
            'open' => $plan->state === 'planned', 'langs' => array_map(fn (string $l): array => ['key' => $l, 'title' => $this->rules->languages[$l]], array_keys($texts)), 'texts' => $texts, 'parts' => array_column($sheet->body['parts'], 'key'),
            // What the hospital does with an answer is not said here: people would answer for the program.
            'questions' => array_map(fn (array $q): array => ['key' => $q['key'], 'kind' => $q['kind']], $sheet->body['questions']), 'stops' => array_map(fn (array $s): array => array_diff_key($s, ['words' => 0]), $this->pages->stops($o, $sheet, $country)),
            'said' => $said === null || $said->sheet_id !== $sheet->id ? null : ['answers' => $said->body['answers'], 'at' => $this->pages->time($said->created_at, $country)], 'before' => $said === null || $said->sheet_id === $sheet->id ? [] : $this->before($said, $sheet),
            'timesRead' => $state['times'], 'read' => $state['read'], 'no' => $state['no'], 'ready' => $state['ready'], 'yes' => app(MyYes::class)->forOperation($o->id, $country),
            'asks' => array_values($lines->where('kind', 'ask')->map(fn (OperationLine $l): array => ['id' => $l->id, 'words' => $l->body['words'], 'at' => $this->pages->time($l->created_at, $country), 'reply' => ($r = $replies->get($l->id)) === null ? null : ['words' => $r->body['words'], 'by' => $r->by, 'at' => $this->pages->time($r->created_at, $country)]])->all()),
        ];
    }

    /**
     * Answers to an older version, where the question is the same to the letter. The person still has to send them.
     *
     * @return array<string, string>
     */
    private function before(OperationLine $said, OperationSheet $sheet): array
    {
        $old = collect(OperationSheet::query()->findOrFail($said->sheet_id)->body['questions'])->keyBy(fn (array $q): string => "{$q['kind']}/{$q['words']}");
        $out = [];

        foreach ($sheet->body['questions'] as $q) {
            $same = $old->get("{$q['kind']}/{$q['words']}");
            $same === null || $out[$q['key']] = (string) $said->body['answers'][$same['key']];
        }

        return $out;
    }

    /** @return Collection<string, OperationWords> By language */
    private function checked(string $sheet): Collection
    {
        /** @var Collection<string, OperationWords> */
        return OperationWords::query()->where('sheet_id', $sheet)->whereNotNull('checked_at')->whereNull('off_at')->orderBy('lang')->get()->toBase()->keyBy('lang');
    }

    /** @return list<Operation> */
    private function of(CareLink $link, Centre $centre): array
    {
        $plans = StayPlan::query()->where('patient_id', $link->patient_id)->whereIn('state', ['planned', 'here'])->pluck('id');

        // After the beginning nobody has to prepare any more.
        return array_values(Operation::query()->whereIn('plan_id', $plans)->whereNull('off_at')->where(fn ($q) => $q->where('at', '>', now())->orWhere(fn ($r) => $r->whereNull('at')->whereIn('plan_id', StayPlan::query()->where('day', '>=', Country::of($centre->country)->today()->toDateString())->select('id'))))->orderBy('id')->get()->all());
    }

    /** @return list<CareLink> */
    private function links(Account $account): array
    {
        return array_values(CareLink::query()->with('person')->whereIn('person_id', $account->people()->select('id'))->oldest()->orderBy('id')->get()->filter(MyStays::sees(...))->all());
    }
}
