<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\Activity\ActivityLog;
use App\Country\Country;
use App\Reports\CentreReport;
use App\Reports\HqCount;
use App\Reports\HqReport;
use App\Reports\Question;
use App\Reports\ReportBook;
use App\Reports\ReportDesk;
use App\Reports\ReportRules;
use App\Updates\Updates;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as File;
use Inertia\Inertia;
use Inertia\Response;

/** Reports of a centre: ready ones, own ones, on paper and as a file. */
final class ReportsController extends CentreController
{
    public function index(Request $request, ReportDesk $desk, ReportBook $book, ReportRules $rules, HqReport $hq): Response
    {
        $this->open($request);
        [$centre, $me] = [$this->centre($request), $this->me($request)];
        $total = function (string $measure, string $split) use ($desk, $rules, $centre, $me): array {
            $a = $desk->answer(Question::from(['measure' => $measure, 'split' => $split, 'period' => 'month'], $rules), $centre, $me);

            return ['now' => $a['total'], 'before' => $a['before']];
        };

        return Inertia::render('centre/Reports', [
            ...$this->frame($request), 'ready' => $desk->ready($me, $centre), 'saved' => $book->list($me), 'month' => Country::of($centre->country)->today()->startOfMonth()->subMonthNoOverflow()->format('F Y'),
            'numbers' => ['people' => $total('people', 'weekday'), 'visits' => $total('visits', 'weekday'), 'missed' => $total('missedShare', 'weekday'), 'wait' => $total('wait', 'weekday')],
            'weekdays' => $desk->answer(Question::from(['measure' => 'visits', 'split' => 'weekday', 'period' => 'month'], $rules), $centre, $me),
            'safe' => $rules->number('safe'),
            'counted' => ['yes' => $centre->counted_since !== null, 'since' => $centre->counted_since?->toDateString(), 'may' => $me->may(Ability::ManageConnections), 'others' => $centre->counted_since === null ? null : $hq->others()],
        ]);
    }

    public function show(Request $request, ReportDesk $desk, ReportRules $rules, ReportBook $book, ActivityLog $log): Response
    {
        $this->open($request);
        [$centre, $me] = [$this->centre($request), $this->me($request)];
        $saved = $request->filled('id') ? $this->saved($request->string('id')->toString()) : null;
        $saved === null || $book->mayOpen($saved, $me) || abort(404);
        $blocks = $desk->blocks($me, $centre);
        // Without a question the page shows the blocks, with the first one chosen.
        $said = $saved === null || $request->filled('measure') ? $request->query() : $saved->question;
        $q = Question::from(isset($said['measure']) ? $said : ['measure' => 'visits', 'split' => 'weekday', 'period' => 'month'], $rules);
        $answer = $desk->answer($q, $centre, $me);
        $request->filled('measure') || $saved !== null ? $log->centre($me, 'report.opened', ['title' => $this->title($answer, $q)]) : null;

        return Inertia::render('centre/ReportAnswer', [
            ...$this->frame($request), 'question' => $q->facts(), 'answer' => $answer, 'blocks' => $blocks, 'safe' => $rules->number('safe'), 'round' => $rules->number('round'),
            'roles' => array_map(fn (string $r): array => ['key' => $r, 'title' => $this->roles->title($r)], $rules->shareWith()),
            'saved' => $saved === null ? null : ['id' => $saved->id, 'name' => $saved->name, 'roles' => $saved->roles, 'every' => $saved->every, 'may' => $book->mayChange($saved, $me)],
            'build' => $request->boolean('build'),
        ]);
    }

    /** The same numbers as on the page, small groups left out. */
    public function file(Request $request, ReportDesk $desk, ReportRules $rules, ActivityLog $log): File
    {
        $this->open($request);
        $q = Question::from($request->query(), $rules);
        $a = $desk->answer($q, $this->centre($request), $this->me($request));
        $log->centre($this->me($request), 'report.taken', ['title' => $this->title($a, $q)]);
        $money = fn (?int $v): string => match (true) {
            $v === null => 'too few', $a['unit'] === 'money' => number_format($v / 100, 2, '.', ''), default => (string) $v,
        };
        $lines = [[$a['title'].' by '.mb_strtolower($a['splitTitle'])], [$a['about']], ['Filters', $this->filters($q, $desk->blocks($this->me($request), $this->centre($request))['filters'])], ['Made', $a['made']], [], [$a['splitTitle'], "{$a['from']} to {$a['to']}", "{$a['beforeFrom']} to {$a['beforeTo']}"]];

        foreach ($a['rows'] as $r) {
            $lines[] = [$r['name'], $r['hidden'] ? 'too few' : $money($r['now']), $r['hiddenBefore'] ? 'too few' : $money($r['before'])];
        }

        $lines[] = ['All', $money($a['total']), $money($a['before'])];
        $a['small'] > 0 && $lines[] = [$a['small'] === 1 ? 'One group is too small and is left out' : "{$a['small']} groups are too small and are left out"];
        $text = implode("\r\n", array_map(fn (array $line): string => implode(',', array_map(self::cell(...), $line)), $lines))."\r\n";

        // The mark at the start tells Excel that the letters are UTF-8.
        return response("\u{FEFF}".$text, 200, ['Content-Type' => 'text/csv; charset=UTF-8', 'Content-Disposition' => 'attachment; filename="report-'.$q->measure.'-'.$q->split.'-'.$a['to'].'.csv"', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    /** The browser prints by itself. The page tells us, so it stands in the activity. */
    public function printed(Request $request, ReportDesk $desk, ReportRules $rules, ActivityLog $log): File
    {
        $this->open($request);
        $q = Question::from($request->all(), $rules);
        $log->centre($this->me($request), 'report.printed', ['title' => $this->title($desk->answer($q, $this->centre($request), $this->me($request)), $q)]);

        return response()->noContent();
    }

    public function store(Request $request, ReportBook $book, ReportRules $rules): RedirectResponse
    {
        $this->open($request);

        return $this->keep(null, $request, $book, $rules);
    }

    public function update(Request $request, ReportBook $book, ReportRules $rules): RedirectResponse
    {
        $this->open($request);
        $report = $this->saved($this->named($request, 'report'));
        $book->mayOpen($report, $this->me($request)) || abort(404);

        return $this->keep($report, $request, $book, $rules);
    }

    public function destroy(Request $request, ReportBook $book): RedirectResponse
    {
        $this->open($request);
        $report = $this->saved($this->named($request, 'report'));
        $book->mayOpen($report, $this->me($request)) || abort(404);
        $book->delete($report, $this->me($request));

        return to_route('centre.reports')->with('message', $this->done('The report is deleted', 'Only the question is gone. The numbers of your centre stay.'));
    }

    /** Only the owner says yes or no. */
    public function count(Request $request, HqCount $count, ActivityLog $log): RedirectResponse
    {
        $this->open($request, Ability::ManageConnections);
        $yes = $request->validate(['yes' => ['required', 'boolean']])['yes'];
        $count->agree($this->centre($request), (bool) $yes, $this->me($request));
        $log->centre($this->me($request), $yes ? 'report.counted' : 'report.not_counted');

        return to_route('centre.reports')->with('message', $yes ? $this->done('Your centre counts too', 'From the next whole month on, and only together with at least four other centres. You can stop at any time.') : $this->done('We stopped counting', 'What was not yet added up is deleted.'));
    }

    private function keep(?CentreReport $report, Request $request, ReportBook $book, ReportRules $rules): RedirectResponse
    {
        $said = $request->validate(['name' => ['required', 'string', 'max:60'], 'question' => ['required', 'array'], 'roles' => ['present', 'array'], 'roles.*' => ['string'], 'every' => ['required', 'string']], ['name.required' => 'Give the report a name.']);
        $saved = $book->save($report, $said['name'], Question::from($said['question'], $rules), array_values(array_unique($said['roles'])), $said['every'], $this->me($request));

        return to_route('centre.report.show', ['id' => $saved->id])->with('message', $this->done('The report is saved', $said['roles'] === [] ? 'You find it under Reports. Only you can see it.' : 'You find it under Reports. The roles that you chose see it too.'));
    }

    private function saved(string $id): CentreReport
    {
        abort_unless(str($id)->isUuid(), 404);

        return CentreReport::query()->findOrFail($id);
    }

    /** @param  array{title: string, splitTitle: string, from: string, to: string, ...}  $a */
    private function title(array $a, Question $q): string
    {
        return $a['title'].' by '.mb_strtolower($a['splitTitle']).", {$a['from']} to {$a['to']}".($q->filters === [] ? '' : ', '.count($q->filters).' '.(count($q->filters) === 1 ? 'filter' : 'filters'));
    }

    /** @param  array<string, list<array{value: string, name: string}>>  $words */
    private function filters(Question $q, array $words): string
    {
        return $q->filters === [] ? 'None' : implode(', ', array_map(fn (string $key, string $value): string => array_column($words[$key], 'name', 'value')[$value] ?? 'Not known', array_keys($q->filters), $q->filters));
    }

    /** A program for tables runs a cell that begins like a sum. A quote in front stops that. */
    private static function cell(string $value): string
    {
        $value = preg_match('/^[=+\-@\t\r]/', $value) === 1 && ! is_numeric($value) ? "'{$value}" : $value;

        return '"'.str_replace('"', '""', $value).'"';
    }

    private function open(Request $request, Ability $ability = Ability::SeeReports): void
    {
        $this->allow($request, Ability::SeeReports);
        $this->allow($request, $ability);
        abort_unless(app(Updates::class)->has(ReportDesk::UPDATE, $this->centre($request)), 404);
    }
}
