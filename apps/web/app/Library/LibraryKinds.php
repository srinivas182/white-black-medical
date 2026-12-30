<?php

declare(strict_types=1);

namespace App\Library;

use App\Access\Ability;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Quality\CheckList;
use App\Quality\QualityRules;
use App\Quality\RoundDesk;
use App\Quality\TaskDesk;
use App\Reports\CentreReport;
use App\Reports\Question;
use App\Reports\ReportBook;
use App\Reports\ReportDesk;
use App\Reports\ReportRules;
use App\Updates\Updates;
use App\Ways\Way;
use App\Ways\WayBook;
use App\Ways\WayDesk;
use App\Ways\WayRules;
use Illuminate\Support\Str;
use Throwable;

/** The things that can be lent, how each one leaves a centre, and how it comes into another one. */
final readonly class LibraryKinds
{
    public const array ALL = ['way', 'list', 'report'];

    /** Told in own words, and not a copy of something. */
    public const string LESSON = 'lesson';

    public function __construct(private Updates $updates, private WayRules $ways, private WayDesk $wayDesk, private QualityRules $quality, private RoundDesk $rounds, private ReportRules $reports, private ReportBook $book, private Lessons $lessons, private LessonRules $words) {}

    /** @return list<string> What this person may send and take here */
    public function of(Centre $centre, StaffMember $me): array
    {
        $copies = array_filter(self::ALL, fn (string $k): bool => $me->may(Ability::UseLibrary) && $this->updates->has(['way' => WayBook::UPDATE, 'list' => TaskDesk::UPDATE, 'report' => ReportDesk::UPDATE][$k], $centre)
            && $me->may(['way' => Ability::PlanDiary, 'list' => Ability::HandleSafety, 'report' => Ability::SeeReports][$k]));

        return [...array_values($copies), ...($me->may(Ability::UseLessons) && $this->lessons->on($centre) ? [self::LESSON] : [])];
    }

    /**
     * @param  list<string>  $kinds
     * @return list<array{kind: string, id: string, title: string}>
     */
    public function mine(array $kinds, StaffMember $me): array
    {
        $rows = [];

        if (in_array('way', $kinds, true)) {
            foreach (Way::query()->whereHas('versions', fn ($q) => $q->where('state', 'live'))->orderBy('name')->get() as $w) {
                $rows[] = ['kind' => 'way', 'id' => $w->id, 'title' => $w->name];
            }
        }

        if (in_array('list', $kinds, true)) {
            foreach (CheckList::query()->where(['active' => true, 'kind' => 'ticks'])->orderBy('name')->get() as $l) {
                $rows[] = ['kind' => 'list', 'id' => $l->id, 'title' => $l->name];
            }
        }

        if (in_array('report', $kinds, true)) {
            foreach (CentreReport::query()->get()->filter(fn (CentreReport $r): bool => $this->book->mayOpen($r, $me)) as $r) {
                $rows[] = ['kind' => 'report', 'id' => $r->id, 'title' => $r->name];
            }
        }

        return $rows;
    }

    /**
     * Only what others need. No service, no person, no mark of this centre.
     *
     * @return array<string, mixed>
     */
    public function pack(string $kind, string $id, StaffMember $me): array
    {
        if ($kind === 'way') {
            // Only what people here really work with.
            $steps = Way::query()->findOrFail($id)->versions()->where('state', 'live')->firstOrFail()->steps;

            return ['steps' => array_map(fn (array $s): array => array_intersect_key($s, array_flip(['key', 'title', 'note', 'part', 'who', 'must', 'sign', 'minutes', 'place', 'photo'])), $steps)];
        }

        if ($kind === 'list') {
            $list = CheckList::query()->where(['active' => true, 'kind' => 'ticks'])->findOrFail($id);

            return ['lines' => array_column($list->lines, 'text'), 'every' => $list->every];
        }

        $report = CentreReport::query()->findOrFail($id);
        $this->book->mayOpen($report, $me) || abort(404);
        $q = $report->question;
        // A service has another number in each centre.
        unset($q['filters']['service']);

        return ['measure' => $q['measure'], 'split' => $q['split'], 'period' => $q['period'], 'filters' => $q['filters']];
    }

    /**
     * A copy, and never in use by itself.
     *
     * @param  array<string, mixed>  $body
     * @return string Where it stands now
     */
    public function put(string $kind, string $name, array $body, StaffMember $me): string
    {
        if ($kind === self::LESSON) {
            // Nothing to switch on. It is a story, and the centre decides what it does with it.
            return '/centre/library';
        }

        if ($kind === 'way') {
            $steps = array_values(array_map(fn (array $s): array => [...$s, 'id' => $s['key'] ?? 'own-'.Str::lower(Str::random(10))], $body['steps']));

            return "/centre/steps/{$this->wayDesk->save(null, $name, [], $steps, $me)->way_id}";
        }

        if ($kind === 'list') {
            return "/centre/quality/lists/{$this->rounds->list(null, $name, 'ticks', $body['lines'], $body['every'], false)->id}/change";
        }

        $q = Question::from($body, $this->reports);
        $this->book->save(null, $name, $q, [], 'never', $me);

        return '/centre/reports';
    }

    /**
     * What somebody reads before sending, allowing or taking it.
     *
     * @param  array<string, mixed>  $body
     * @return list<array{text: string, note: string}>
     */
    public function lines(string $kind, array $body): array
    {
        return match ($kind) {
            'way' => array_values(array_map(fn (array $s): array => ['text' => (string) $s['title'], 'note' => implode('. ', array_filter([(string) $s['note'], 'By: '.$this->ways->whoTitle((string) $s['who']), $s['must'] ? '' : 'Can be left out', ($s['minutes'] ?? null) === null ? '' : "Within {$s['minutes']} minutes", ($s['sign'] ?? false) ? 'The patient signs' : '']))], $body['steps'])),
            'list' => [...array_values(array_map(fn (string $l): array => ['text' => $l, 'note' => ''], $body['lines'])), ['text' => 'How often', 'note' => (string) ($this->quality->all['every'][(string) $body['every']] ?? '')]],
            self::LESSON => [['text' => 'What we changed', 'note' => (string) $body['did']], ['text' => 'What was different after', 'note' => (string) $body['after']], ['text' => 'How do we know', 'note' => ($this->words->known[$body['known']] ?? '').". Tried for {$body['weeks']} weeks"], ['text' => 'About', 'note' => $this->words->topics[$body['topic']]['title'] ?? '']],
            default => $this->question($body),
        };
    }

    /**
     * Own words for people who give care, or things that they look at: then a doctor has to read it.
     *
     * @param  array<string, mixed>  $body
     */
    public function forCare(string $kind, array $body): bool
    {
        if ($kind === self::LESSON) {
            return $this->words->topics[$body['topic']]['care'] ?? true;
        }

        return $kind === 'way' && array_any($body['steps'], fn (array $s): bool => $s['key'] === null && ! in_array($s['who'], ['desk', 'any'], true));
    }

    /**
     * @param  array<string, mixed>  $body
     * @return list<array{text: string, note: string}>
     */
    private function question(array $body): array
    {
        try {
            $q = Question::from($body, $this->reports);
        } catch (Throwable) {
            // One old thing may not close the whole shelf.
            return [['text' => 'This report does not fit to the program any more', 'note' => '']];
        }

        return [['text' => 'It counts', 'note' => $this->reports->measures[$q->measure]['title']], ['text' => 'Split by', 'note' => $this->reports->splits[$q->split]['title']], ['text' => 'Days', 'note' => $this->reports->periods()[$q->period]['title']],
            ...array_map(fn (string $k, string $v): array => ['text' => 'Only', 'note' => (string) $this->reports->words($k)[$v]], array_keys($q->filters), $q->filters)];
    }
}
