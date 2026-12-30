<?php

declare(strict_types=1);

namespace App\AfterHome;

use App\Booking\CareLink;
use App\Booking\LinkedFiles;
use App\Centres\Centre;
use App\Country\Country;
use App\GoingHome\HomePaper;
use App\Identity\Account;
use App\Patients\Deaths;
use App\Refusal;
use App\Wards\MyStays;
use App\Wards\Stay;

/** On the page for home: how are you, the things that come, and the report before it goes to the next doctor. */
final readonly class MyAfterHome
{
    public function __construct(private LinkedFiles $files, private AfterDesk $desk, private NextDesk $next, private NextPages $reports, private AfterPages $pages) {}

    /** @return ?array<string, mixed> Null: it is off. Called inside the centre */
    public function part(Stay $stay, Centre $centre): ?array
    {
        if (! $this->desk->on($centre) || Deaths::has($stay->patient_id)) {
            return null;
        }

        $country = Country::of($centre->country);
        $lines = AfterDesk::lines($stay->id);
        $rule = AfterRule::now();
        $said = $lines->whereIn('kind', ['said', 'called'])->last();
        $seen = $said === null ? null : $lines->first(fn (AfterLine $l): bool => $l->kind === 'seen' && $l->body['of'] === $said->id);
        $report = NextPages::signed($stay);

        return [
            'questions' => $rule !== null && AfterDesk::open($stay, $rule, $lines, $centre) ? ['rule' => $rule->id, 'list' => array_map(fn (array $q): array => ['key' => $q['key'], 'words' => $q['words']], $rule->body['questions'])] : null,
            // Which answer worries is not hidden, but why stays with the hospital.
            'said' => $said === null ? null : ['at' => NextPages::time($said->created_at, $country), 'phone' => $said->kind === 'called', 'answers' => array_map(fn (array $a): array => ['words' => $a['words'], 'answer' => $a['answer']], $said->body['answers']), 'words' => (string) $said->body['words'], 'agreed' => $said->body['agreed'] ?? null, 'look' => $said->body['look'], 'seen' => $seen === null ? null : ['by' => $seen->by, 'at' => NextPages::time($seen->created_at, $country)]],
            'things' => array_values(array_map(fn (array $t): array => array_intersect_key($t, ['id' => 0, 'name' => 0, 'from' => 0, 'phone' => 0, 'needed' => 0, 'back' => 0, 'state' => 0]), array_filter($this->pages->things($lines, $country, $country->today()->toDateString()), fn (array $t): bool => $t['state'] !== 'off'))),
            'report' => $report === null ? null : [...$this->reports->report($report, $country), 'doors' => $this->reports->doors($report, $country, false)],
        ];
    }

    /**
     * @param  array<array-key, mixed>  $answers
     * @return bool Whether an answer worries
     */
    public function said(Account $account, string $linkId, string $paper, string $rule, array $answers, string $words, string $key): bool
    {
        return $this->inside($account, $linkId, $paper, fn (Stay $stay, Centre $centre, string $by): array => [$this->desk->said($stay, $rule, $answers, $words, $by, $key, $centre)])[0];
    }

    public function answer(Account $account, string $linkId, string $paper, string $door, bool $yes): void
    {
        $this->inside($account, $linkId, $paper, function (Stay $stay, Centre $centre, string $by) use ($door, $yes): array {
            $this->mine($stay, $door);
            $this->next->answer($door, $yes, $by, 'app', null);

            return [true];
        });
    }

    /** A yes can be taken back at any time. */
    public function stop(Account $account, string $linkId, string $paper, string $door): void
    {
        $this->inside($account, $linkId, $paper, function (Stay $stay, Centre $centre, string $by) use ($door): array {
            $this->mine($stay, $door);
            $this->next->stop($door, 'patient', $by, null);

            return [true];
        });
    }

    private function mine(Stay $stay, string $door): void
    {
        NextDoor::query()->whereKey($door)->whereIn('report_id', NextReport::query()->where('stay_id', $stay->id)->select('id'))->exists() || abort(404);
    }

    /**
     * @param  \Closure(Stay, Centre, string): array{bool}  $work
     * @return array{bool}
     */
    private function inside(Account $account, string $linkId, string $paperId, \Closure $work): array
    {
        $link = CareLink::mine($account, $linkId);
        abort_unless(MyStays::sees($link), 404);
        $self = $account->people()->where('relation', 'self')->first();
        $name = $self === null ? 'The account of the patient' : "{$self->first_name} {$self->last_name}";
        $by = $link->person->relation === 'self' ? $name : "{$name}, for {$link->person->first_name}";

        return $this->files->inside($link, function (Centre $centre) use ($link, $paperId, $work, $by): array {
            $paper = $this->desk->on($centre) ? HomePaper::query()->whereNotNull('signed_at')->whereIn('stay_id', Stay::query()->where('patient_id', $link->patient_id)->select('id'))->find($paperId) : null;
            $paper ?? abort(404);
            $paper->off_at === null || throw new Refusal('There is a new page. Read it first.');

            return $work(Stay::query()->findOrFail($paper->stay_id), $centre, $by);
        }) ?? abort(404);
    }
}
