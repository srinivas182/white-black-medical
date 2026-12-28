<?php

declare(strict_types=1);

namespace App\Teaching;

use App\Access\Ability;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Lab\BenchReport;
use App\Refusal;
use App\Updates\Updates;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Short lessons for one person, and answers about the program. It teaches buttons, never medicine.
 *
 * @phpstan-import-type Course from TeachRules
 */
final readonly class TeachDesk
{
    public const string UPDATE = 'teach';

    public function __construct(private TeachRules $rules, private Updates $updates, private ChampionDesk $champions, private BenchReport $bench) {}

    public function on(Centre $centre): bool
    {
        return $this->updates->has(self::UPDATE, $centre);
    }

    /** @return array<string, mixed> */
    public function page(Centre $centre, StaffMember $me): array
    {
        $courses = $this->courses($centre, $me);
        $zone = Country::of($centre->country)->timezone;
        $done = LessonStep::query()->where('staff_member_id', $me->id)->orderBy('version')->get()->keyBy('step');
        $steps = [];

        foreach ($courses as $c) {
            foreach ($c['steps'] as $s) {
                $line = $done->get("{$c['key']}.{$s['key']}");
                $steps["{$c['key']}.{$s['key']}"] = $line === null ? null : ['day' => $line->created_at->copy()->setTimezone($zone)->toDateString(), 'old' => $line->version < $s['version']];
            }
        }

        $manages = $me->may(Ability::ManageTeam);
        $team = $manages ? $this->team($centre) : [];
        $now = $this->champions->now();
        $asked = $this->champions->asked();
        $leads = $now?->staff_member_id === $me->id;
        $names = StaffMember::query()->where('status', 'active')->get()->pluck('name', 'id');

        return [
            'courses' => (object) array_map(fn (array $c): array => array_column($c['steps'], 'key'), array_column($courses, null, 'key')), 'steps' => (object) $steps,
            'articles' => $this->articles($centre, $me), 'team' => $team, 'manages' => $manages, 'practising' => $centre->practice_of !== null,
            'champion' => $now === null ? null : ['name' => $names->get($now->staff_member_id, ''), 'since' => $now->since?->copy()->setTimezone($zone)->toDateString(), 'me' => $leads],
            // Who was asked is between those two, and the managers.
            'asked' => $asked === null || ! ($manages || $leads || $asked->staff_member_id === $me->id) ? null : ['name' => $names->get($asked->staff_member_id, ''), 'me' => $asked->staff_member_id === $me->id],
            'colleagues' => $manages || $leads ? array_values($names->except(array_filter([$now?->staff_member_id, $asked?->staff_member_id]))->map(fn (string $n, string $id): array => ['id' => $id, 'name' => $n])->sortBy('name')->all()) : [],
            'news' => $leads ? DB::table('champion_news')->orderByDesc('created_at')->orderByDesc('id')->limit(5)->get(['id', 'title', 'words', 'created_at'])->map(fn (object $n): array => ['id' => $n->id, 'title' => $n->title, 'words' => $n->words, 'day' => Carbon::parse($n->created_at)->setTimezone($zone)->toDateString()])->all() : [],
        ];
    }

    /** @return ?array{left: int, minutes: int, asked: bool} What My day says. Null: nothing */
    public function card(Centre $centre, StaffMember $me): ?array
    {
        if ($centre->practice_of !== null || ! $this->on($centre)) {
            return null;
        }

        $done = $this->doneOf([$me->id])->get($me->id, []);
        $open = [];

        foreach ($this->courses($centre, $me) as $c) {
            foreach ($c['steps'] as $s) {
                ($done["{$c['key']}.{$s['key']}"] ?? 0) < $s['version'] && $open[] = $s['minutes'];
            }
        }

        $asked = $this->champions->asked()?->staff_member_id === $me->id;

        return $open === [] && ! $asked ? null : ['left' => count($open), 'minutes' => array_sum($open), 'asked' => $asked];
    }

    /** True: right, and written down. False: another answer is right, and nobody learns of it. */
    public function learn(Centre $centre, StaffMember $me, string $step, int $answer): bool
    {
        $centre->practice_of === null || throw new Refusal('This is the practice centre. Go back to your own centre, so that it counts for you.');

        foreach ($this->courses($centre, $me) as $c) {
            foreach ($c['steps'] as $s) {
                if ("{$c['key']}.{$s['key']}" !== $step) {
                    continue;
                }

                if ($s['right'] !== $answer) {
                    return false;
                }

                LessonStep::query()->insertOrIgnore(['id' => (string) str()->uuid7(), 'centre_id' => $centre->id, 'staff_member_id' => $me->id, 'step' => $step, 'version' => $s['version'], 'created_at' => now()]);

                return true;
            }
        }

        throw new Refusal('This step is not for your work here.');
    }

    public function vote(Centre $centre, StaffMember $me, string $article, bool $helped): void
    {
        in_array($article, $this->articles($centre, $me), true) || throw new Refusal('This answer is not here any more. Load the page again.');
        DB::table('answer_votes')->upsert([['article' => $article, 'mark' => $this->mark("vote|{$article}", $me->id), 'helped' => $helped, 'created_at' => now()]], ['article', 'mark'], ['helped']);
    }

    /** Somebody found nothing and says so. The words are kept only when many people in several centres miss the same. */
    public function missed(StaffMember $me, string $typed): void
    {
        $words = str($typed)->lower()->squish()->toString();
        preg_match('/^[\p{L}][\p{L} \'-]{2,39}$/u', $words) === 1 || throw new Refusal('Write one to four words, without numbers and without a name.');
        count(explode(' ', $words)) <= 4 || throw new Refusal('Write one to four words, without numbers and without a name.');
        $about = $this->mark('words', $words);

        DB::transaction(function () use ($me, $words, $about): void {
            DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', ["gap:{$about}"]);
            DB::table('answer_gaps')->insertOrIgnore(['words_mark' => $about, 'mark' => $this->mark('gap', $me->id), 'place' => $this->mark('place', $me->centre_id), 'created_at' => now()]);
            $many = DB::table('answer_gaps')->where('words_mark', $about)->selectRaw('count(*) as people, count(distinct place) as places')->first();

            if ($many !== null && $many->people >= $this->rules->number('leastPeople') && $many->places >= $this->rules->number('leastPlaces')) {
                DB::table('answer_wishes')->upsert([['words' => $words, 'people' => $many->people, 'created_at' => now()]], ['words'], ['people']);
            }
        });
    }

    /** Called inside a centre: has everybody done what belongs to the own work? HQ gets three words, no number and no name. */
    public function count(Centre $centre): void
    {
        $team = $this->team($centre);
        $of = fn (array $all): string => $all === [] ? 'nobody' : (in_array(false, $all, true) ? (in_array(true, $all, true) ? 'some' : 'none') : 'all');
        $courses = [];

        foreach (array_column($this->rules->courses, 'key') as $key) {
            $said = $of(array_values(array_filter(array_map(fn (array $p): ?bool => $p['courses'][$key] ?? null, $team), is_bool(...))));
            $said === 'nobody' || $courses[$key] = $said;
        }

        $whole = $of(array_map(fn (array $p): bool => ! in_array(false, $p['courses'], true), $team));
        // Somebody has done one course and not the other: that is a beginning.
        $reach = $whole === 'none' && array_diff($courses, ['none']) !== [] ? 'some' : $whole;
        DB::table('teach_counts')->upsert([['for_centre_id' => $centre->id, 'reach' => $reach, 'courses' => json_encode((object) $courses, JSON_THROW_ON_ERROR), 'counted_at' => now()]], ['for_centre_id'], ['reach', 'courses', 'counted_at']);
    }

    /** Nothing about a search stays longer than it has to. */
    public function forget(): void
    {
        $old = now()->subDays($this->rules->number('keepDays'));
        DB::table('answer_gaps')->where('created_at', '<', $old)->delete();
        DB::table('answer_wishes')->where('created_at', '<', $old)->delete();
    }

    /** @return list<array{name: string, courses: array<string, bool>}> Done or not. Never when, how often or how long */
    private function team(Centre $centre): array
    {
        $people = StaffMember::query()->where('status', 'active')->get();
        $done = $this->doneOf(array_values($people->map(fn (StaffMember $p): string => $p->id)->all()));
        $out = [];

        foreach ($people as $p) {
            $has = $done->get($p->id, []);
            $courses = array_map(fn (array $c): bool => array_all($c['steps'], fn (array $s): bool => ($has["{$c['key']}.{$s['key']}"] ?? 0) >= $s['version']), array_column($this->courses($centre, $p), null, 'key'));
            $courses === [] || $out[] = ['name' => $p->name, 'courses' => $courses];
        }

        usort($out, fn (array $a, array $b): int => $a['name'] <=> $b['name']);

        return $out;
    }

    /**
     * @param  list<string>  $people
     * @return Collection<string, array<string, int>> Person: step and the newest version done
     */
    private function doneOf(array $people): Collection
    {
        /** @var Collection<string, array<string, int>> */
        return LessonStep::query()->whereIn('staff_member_id', $people)->orderBy('version')->get()->groupBy('staff_member_id')->map(fn (Collection $m): array => $m->pluck('version', 'step')->all());
    }

    /** @return list<Course> Only what this person does here, and only steps about pages that are open */
    private function courses(Centre $centre, StaffMember $me): array
    {
        $out = [];

        foreach ($this->rules->courses as $c) {
            $c['steps'] = $this->may($c['can'], $centre, $me) ? array_values(array_filter($c['steps'], fn (array $s): bool => $this->updates->has($s['needs'], $centre))) : [];
            $c['steps'] === [] || $out[] = $c;
        }

        return $out;
    }

    /** @return list<string> */
    private function articles(Centre $centre, StaffMember $me): array
    {
        return array_values(array_map(fn (array $a): string => $a['key'], array_filter($this->rules->articles, fn (array $a): bool => $this->may($a['can'], $centre, $me) && $this->updates->has($a['needs'], $centre))));
    }

    private function may(string $can, Centre $centre, StaffMember $me): bool
    {
        // Nobody has to learn about a laboratory that is not there.
        $lab = fn (): bool => $this->hasLab($centre->id);

        return match ($can) {
            'order' => $me->may(Ability::OrderTests), 'take' => $me->may(Ability::TakeSamples), 'samples' => $me->may(Ability::SeeSamples), 'show' => $me->may(Ability::ShowResults),
            'bench' => ($me->may(Ability::TypeResults) || $me->may(Ability::ReleaseResults)) && $lab(), default => $me->may(Ability::KeepLab) && $lab(),
        };
    }

    /** Asked once for each centre, also when the whole team is counted. */
    private function hasLab(string $centre): bool
    {
        return once(fn (): bool => $centre !== '' && $this->bench->isUsed());
    }

    private function mark(string $about, string $of): string
    {
        return hash_hmac('sha256', "teach|{$about}|{$of}", config()->string('app.key'));
    }
}
