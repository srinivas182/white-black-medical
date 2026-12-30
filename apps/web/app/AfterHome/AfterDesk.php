<?php

declare(strict_types=1);

namespace App\AfterHome;

use App\Activity\ActivityLog;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\GoingHome\HomeDesk;
use App\GoingHome\HomePages;
use App\GoingHome\HomePaper;
use App\Look\Looks;
use App\Messages\Messenger;
use App\Patients\Deaths;
use App\Patients\Patient;
use App\Refusal;
use App\Updates\Updates;
use App\Wards\Stay;
use App\Wards\WardBook;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/** How is somebody after some days at home? In the app or by phone. And the things that this person needs there. */
final readonly class AfterDesk
{
    public const string UPDATE = 'after-home';

    public function __construct(private WardBook $book, private HomeDesk $home, private Updates $updates, private AfterRules $rules, private ActivityLog $log, private Messenger $messenger, private Looks $looks) {}

    public function on(Centre $centre): bool
    {
        return $this->home->on($centre) && $this->updates->has(self::UPDATE, $centre);
    }

    /**
     * What is still missing, for each question. An answer that worries needs no words from the patient, but it does from us.
     *
     * @param  array<array-key, mixed>  $answers
     * @return array<string, string>
     */
    public static function missing(AfterRule $rule, array $answers): array
    {
        $errors = [];

        foreach ($rule->body['questions'] as $q) {
            in_array($answers[$q['key']] ?? null, ['yes', 'no', 'unknown'], true) || $errors["answers.{$q['key']}"] = 'Choose one.';
        }

        return $errors;
    }

    /**
     * @param  array<array-key, mixed>  $answers
     * @return bool Whether an answer worries
     */
    public function said(Stay $stay, string $rule, array $answers, string $words, string $by, string $key, Centre $centre): bool
    {
        return $this->book->alone(function () use ($stay, $rule, $answers, $words, $by, $key, $centre): bool {
            $stay = $this->gone($stay->id);
            $there = AfterLine::query()->where('key', $key)->first();

            if ($there !== null) {
                return (bool) $there->body['look'];
            }

            $now = $this->rule($rule);
            self::open($stay, $now, self::lines($stay->id), $centre) || throw new Refusal('These questions are answered already. Has something changed? Then please call.');
            $missing = self::missing($now, $answers);
            $missing === [] || throw ValidationException::withMessages($missing);
            $given = self::answers($now, $answers);
            $look = in_array(true, array_column($given, 'look'), true);
            $this->add($stay, 'said', ['answers' => $given, 'words' => $words, 'look' => $look], $by, $key);

            return $look;
        });
    }

    /**
     * @param  array<array-key, mixed>  $answers
     * @return bool Whether an answer worries
     */
    public function called(string $stayId, string $rule, array $answers, string $who, string $words, string $agreed, string $key, StaffMember $me): bool
    {
        return $this->book->alone(function () use ($stayId, $rule, $answers, $who, $words, $agreed, $key, $me): bool {
            $stay = $this->gone($stayId);
            $given = self::answers($this->rule($rule), $answers);
            $look = in_array(true, array_column($given, 'look'), true);

            if (! AfterLine::query()->where('key', $key)->exists()) {
                $this->add($stay, 'called', ['answers' => $given, 'who' => $who, 'words' => $words, 'agreed' => $agreed, 'look' => $look], $me->name, $key, $me);
                $this->log->centre($me, 'after.called', [], patientId: $stay->patient_id);
            }

            return $look;
        });
    }

    /** Nobody took the phone. */
    public function missed(string $stayId, string $words, string $key, StaffMember $me): void
    {
        $this->write($stayId, 'missed', ['words' => $words], $key, $me, 'after.missed');
    }

    /** Nobody asks any more: this person does not want it, or could not be reached. */
    public function stop(string $stayId, string $why, string $key, StaffMember $me): void
    {
        $this->write($stayId, 'stop', ['words' => $why], $key, $me, 'after.stopped');
    }

    /** A doctor has looked at an answer that worries, and writes what happens now. */
    public function seen(string $stayId, int $line, string $words, string $key, StaffMember $me): void
    {
        $this->book->alone(function () use ($stayId, $line, $words, $key, $me): void {
            $stay = $this->gone($stayId);
            $lines = self::lines($stay->id);
            $of = $lines->first(fn (AfterLine $l): bool => $l->id === $line && in_array($l->kind, ['said', 'called'], true)) ?? abort(404);

            if ($lines->contains(fn (AfterLine $l): bool => $l->kind === 'seen' && $l->body['of'] === $of->id)) {
                $lines->contains('key', $key) || throw new Refusal('Somebody has looked at this already.');

                return;
            }

            $this->add($stay, 'seen', ['of' => $of->id, 'words' => $words], $me->name, $key, $me);
            $this->log->centre($me, 'after.seen', [], patientId: $stay->patient_id);
        });
    }

    /** @param  array{name: string, from: string, phone: string, needed: ?string, back: ?string}  $thing */
    public function thing(string $stayId, array $thing, string $key, StaffMember $me): void
    {
        $this->book->alone(function () use ($stayId, $thing, $key, $me): void {
            $stay = $this->goes($stayId);

            if (! AfterLine::query()->where('key', $key)->exists()) {
                AfterLine::query()->where(['stay_id' => $stay->id, 'kind' => 'thing'])->count() >= $this->rules->number('things') && throw new Refusal('That are too many things for one page.');
                $this->add($stay, 'thing', $thing, $me->name, $key, $me);
                $this->log->centre($me, 'after.thing', ['what' => $thing['name']], patientId: $stay->patient_id);
            }
        });
    }

    public function step(string $stayId, int $line, string $state, string $words, string $key, StaffMember $me): void
    {
        $this->book->alone(function () use ($stayId, $line, $state, $words, $key, $me): void {
            $stay = Stay::query()->findOrFail($stayId);
            $thing = AfterLine::query()->where(['stay_id' => $stay->id, 'kind' => 'thing'])->findOrFail($line);

            if (! AfterLine::query()->where('key', $key)->exists()) {
                $this->add($stay, 'step', ['of' => $thing->id, 'state' => $state, 'words' => $words], $me->name, $key, $me);
                $this->log->centre($me, 'after.step', ['what' => (string) $thing->body['name'], 'state' => mb_strtolower($this->rules->steps[$state])], patientId: $stay->patient_id);
            }
        });
    }

    /** Each hour in the daytime. One message to whoever has the app and a page for home. All others are called. */
    public function ask(Centre $centre): int
    {
        $rule = $this->on($centre) ? AfterRule::now() : null;

        if ($rule === null) {
            return 0;
        }

        $sent = 0;

        foreach ($this->due($centre, $rule) as $stay) {
            $lines = self::lines($stay->id);

            if (! self::open($stay, $rule, $lines, $centre) || $lines->contains('kind', 'asked') || ! $this->canAnswer($stay)) {
                continue;
            }

            try {
                $this->messenger->toPatient('after_home', ['centre' => $this->looks->of($centre)->messageName(), 'link' => route('me.gohome')], Patient::query()->withoutGlobalScope('real')->findOrFail($stay->patient_id));
            } catch (Refusal) {
                // No yes to messages. Somebody calls.
                continue;
            }

            $this->add($stay, 'asked', [], 'Black and White Medicals', (string) str()->uuid());
            $sent++;
        }

        return $sent;
    }

    /** @return Collection<int, Stay> Whoever went home, on whose day or later it is now. Without anybody who has died or is in hospital again */
    public function due(Centre $centre, AfterRule $rule): Collection
    {
        $stays = Stay::query()->where('state', 'gone')->whereNotIn('way', ['died', 'mistake'])->where('ended_at', '>', now()->subDays($this->rules->number('backDays') + $rule->body['days']))->orderBy('ended_at')->orderBy('id')->get()->toBase();
        $dead = Deaths::among(array_values($stays->pluck('patient_id')->map(strval(...))->all()));
        $here = Stay::query()->where('state', 'in')->whereIn('patient_id', $stays->pluck('patient_id'))->pluck('patient_id')->flip();

        return $stays->filter(fn (Stay $s): bool => ! $dead->has($s->patient_id) && ! $here->has($s->patient_id) && self::day($s, $rule, $centre) <= Country::of($centre->country)->today()->toDateString())->values();
    }

    public static function day(Stay $stay, AfterRule $rule, Centre $centre): string
    {
        return ($stay->ended_at ?? now())->copy()->setTimezone(Country::of($centre->country)->timezone)->addDays($rule->body['days'])->toDateString();
    }

    /** @param  Collection<int, AfterLine>  $lines */
    public static function open(Stay $stay, AfterRule $rule, Collection $lines, Centre $centre): bool
    {
        return $stay->state === 'gone' && self::day($stay, $rule, $centre) <= Country::of($centre->country)->today()->toDateString() && ! $lines->contains(fn (AfterLine $l): bool => in_array($l->kind, ['said', 'called', 'stop'], true));
    }

    /** @return Collection<int, AfterLine> */
    public static function lines(string $stayId): Collection
    {
        return AfterLine::query()->where('stay_id', $stayId)->orderBy('id')->get()->toBase();
    }

    /** The questions stand on the page for home. Without it there is nowhere to answer. */
    private function canAnswer(Stay $stay): bool
    {
        return HomePaper::query()->where('stay_id', $stay->id)->whereNotNull('signed_at')->whereNull('off_at')->exists() && app(HomePages::class)->inApp([$stay->patient_id])->isNotEmpty();
    }

    private function rule(string $id): AfterRule
    {
        $rule = AfterRule::now();

        return $rule !== null && $rule->id === $id ? $rule : throw new Refusal('The questions of the hospital have changed. Look at them again.');
    }

    /**
     * @param  array<array-key, mixed>  $answers
     * @return list<array{words: string, answer: string, look: bool}>
     */
    private static function answers(AfterRule $rule, array $answers): array
    {
        return array_map(fn (array $q): array => ['words' => $q['words'], 'answer' => (string) $answers[$q['key']], 'look' => $q['look'] !== '' && in_array($answers[$q['key']], [$q['look'], 'unknown'], true)], $rule->body['questions']);
    }

    private function gone(string $id): Stay
    {
        $stay = $this->goes($id);

        return $stay->state === 'gone' ? $stay : throw new Refusal('This person is still here.');
    }

    private function goes(string $id): Stay
    {
        $stay = Stay::query()->findOrFail($id);
        HomeDesk::goes($stay) && ! Deaths::has($stay->patient_id) || throw new Refusal('This page is for somebody who goes home.');

        return $stay;
    }

    /** @param  array<string, mixed>  $body */
    private function write(string $stayId, string $kind, array $body, string $key, StaffMember $me, string $log): void
    {
        $this->book->alone(function () use ($stayId, $kind, $body, $key, $me, $log): void {
            $stay = $this->gone($stayId);

            if (! AfterLine::query()->where('key', $key)->exists()) {
                $this->add($stay, $kind, $body, $me->name, $key, $me);
                $this->log->centre($me, $log, [], patientId: $stay->patient_id);
            }
        });
    }

    /** @param  array<string, mixed>  $body */
    private function add(Stay $stay, string $kind, array $body, string $by, string $key, ?StaffMember $me = null): void
    {
        AfterLine::create(['stay_id' => $stay->id, 'key' => $key, 'kind' => $kind, 'body' => $body, 'by' => $by, 'staff_id' => $me?->id]);
    }
}
