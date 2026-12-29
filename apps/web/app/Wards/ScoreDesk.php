<?php

declare(strict_types=1);

namespace App\Wards;

use App\Access\Ability;
use App\Activity\ActivityLog;
use App\Care\Measures;
use App\Care\VitalSigns;
use App\Care\WarningLevels;
use App\Centres\StaffMember;
use App\Patients\Patient;
use App\Refusal;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * The warning score of the hospital. We deliver no number: the hospital writes them, its clinical lead signs, and without that there is no score.
 * A score is a help for people who look at the patient. It never says that somebody is well.
 */
final readonly class ScoreDesk
{
    /** Values that are words and no numbers */
    public const array WORDS = ['awake', 'air'];

    public function __construct(private WardRules $rules, private WardBook $book, private ActivityLog $log, private Measures $measures) {}

    /** @param  array{replaces: ?string, name: string, source: string, from: int, to: ?int, pregnant: bool, parts: array<string, mixed>, steps: list<array{from: int, one: ?int, again: int, call: string, words: string}>}  $said */
    public function save(array $said, StaffMember $me): WardScoreRule
    {
        return $this->book->alone(function () use ($said, $me): WardScoreRule {
            $old = $said['replaces'] === null ? null : WardScoreRule::query()->whereNull('off_at')->findOrFail($said['replaces']);
            $said['to'] !== null && $said['to'] < $said['from'] && throw ValidationException::withMessages(['to' => 'This is younger than the first age.']);
            [$parts, $steps] = [$this->parts($said['parts']), $this->steps($said['steps'])];
            // Two drafts of the same rule: the newest one stays.
            $old === null || WardScoreRule::query()->where('replaces_id', $old->id)->whereNull('signed_at')->whereNull('off_at')->update(['off_by' => $me->id, 'off_at' => now()]);
            // A draft that is written again.
            $old !== null && $old->signed_at === null && $old->update(['off_by' => $me->id, 'off_at' => now()]);
            $rule = WardScoreRule::create(['replaces_id' => $old === null || $old->signed_at !== null ? $old?->id : $old->replaces_id, 'name' => $said['name'], 'source' => $said['source'], 'from_age' => $said['from'], 'to_age' => $said['to'], 'pregnant' => $said['pregnant'], 'parts' => $parts, 'steps' => $steps, 'made_by' => $me->id]);
            $this->log->centre($me, 'score.written', ['what' => $said['name']]);

            return $rule;
        });
    }

    public function sign(string $id, string $as, StaffMember $me): void
    {
        $this->book->alone(function () use ($id, $as, $me): void {
            $rule = WardScoreRule::query()->whereNull('off_at')->findOrFail($id);
            $rule->signed_at === null || throw new Refusal('This score is signed already.');
            $rule->made_by !== $me->id || throw new Refusal('Another person has to read and sign what you wrote.');
            $me->may(Ability::RoundWards) || throw new Refusal('A doctor signs this, as the clinical lead.');
            $other = self::signed()->first(fn (WardScoreRule $r): bool => $r->id !== $rule->replaces_id && $r->pregnant === $rule->pregnant && $r->from_age <= ($rule->to_age ?? 200) && $rule->from_age <= ($r->to_age ?? 200));
            $other === null || throw new Refusal("\"{$other->name}\" is for the same people. Take it away first, or change the ages.");
            $rule->update(['signed_by' => $me->id, 'signed_as' => $as, 'signed_at' => now()]);
            $rule->replaces_id === null || WardScoreRule::query()->whereKey($rule->replaces_id)->whereNull('off_at')->update(['off_by' => $me->id, 'off_at' => now()]);
            $this->log->centre($me, 'score.signed', ['what' => $rule->name]);
        });
    }

    public function off(string $id, StaffMember $me): void
    {
        $this->book->alone(function () use ($id, $me): void {
            $rule = WardScoreRule::query()->whereNull('off_at')->findOrFail($id);
            $rule->update(['off_by' => $me->id, 'off_at' => now()]);
            $this->log->centre($me, 'score.off', ['what' => $rule->name]);
        });
    }

    /** @return Collection<int, WardScoreRule> */
    public static function signed(): Collection
    {
        return WardScoreRule::query()->whereNotNull('signed_at')->whereNull('off_at')->orderBy('from_age')->orderBy('id')->get()->toBase();
    }

    /**
     * Which rule is for this person, or why there is none.
     *
     * @param  array<string, int|float|string>  $values
     * @return WardScoreRule|'off'|'nobody'|'ask'
     */
    public function of(Patient $patient, array $values): WardScoreRule|string
    {
        $rules = self::signed();

        if ($rules->isEmpty()) {
            return 'off';
        }

        $age = (int) Carbon::parse($patient->birth_date)->age;
        $said = $values['pregnant'] ?? null;

        if ($said === null && WarningLevels::asksPregnancy($age, $patient->sex)) {
            return 'ask';
        }

        return $rules->first(fn (WardScoreRule $r): bool => $r->pregnant === ($said === 'yes') && $r->from_age <= $age && ($r->to_age === null || $age <= $r->to_age)) ?? 'nobody';
    }

    /**
     * @param  array<string, int|float|string>  $values
     * @return list<string> What the rule needs and nobody has measured. A sum with a hole in it is never shown
     */
    public static function missing(WardScoreRule $rule, array $values): array
    {
        return array_values(array_filter(array_keys($rule->parts), fn (string $k): bool => ! isset($values[$k])));
    }

    /**
     * @param  array<string, int|float|string>  $values
     * @return array{total: int, top: int, points: array<string, int>, step: int}
     */
    public static function count(WardScoreRule $rule, array $values): array
    {
        $points = [];

        foreach ($rule->parts as $key => $part) {
            $points[$key] = in_array($key, self::WORDS, true) ? self::word($part, (string) $values[$key]) : self::band($part, (float) $values[$key]);
        }

        $total = array_sum($points);
        $top = max([0, ...array_values($points)]);
        $step = 0;

        foreach ($rule->steps as $i => $s) {
            if ($total >= $s['from'] || ($s['one'] !== null && $top >= $s['one'])) {
                $step = $i;
            }
        }

        return ['total' => $total, 'top' => $top, 'points' => $points, 'step' => $step];
    }

    public function write(Stay $stay, VitalSigns $set): ?WardScore
    {
        $rule = $this->of(Patient::query()->withoutGlobalScope('real')->findOrFail($stay->patient_id), $set->values);

        return is_string($rule) || self::missing($rule, $set->values) !== [] ? null
            : WardScore::create(['stay_id' => $stay->id, 'patient_id' => $set->patient_id, 'vitals_id' => $set->id, 'rule_id' => $rule->id, 'result' => self::count($rule, $set->values)]);
    }

    /** @return ?array{from: int, one: ?int, again: int, call: string, words: string} */
    public function step(WardScore $score): ?array
    {
        return WardScoreRule::query()->findOrFail($score->rule_id)->steps[$score->result['step']] ?? null;
    }

    /** @param  array<array-key, mixed>  $part */
    private static function word(array $part, string $word): int
    {
        return is_int($part[$word] ?? null) ? $part[$word] : 0;
    }

    /** @param  array<array-key, mixed>  $bands */
    private static function band(array $bands, float $value): int
    {
        /** @var array{to: int|float|null, points: int} $b */
        foreach ($bands as $b) {
            if ($b['to'] === null || $value <= $b['to']) {
                return $b['points'];
            }
        }

        return 0;
    }

    /**
     * @param  array<string, mixed>  $said
     * @return array<string, list<array{to: int|float|null, points: int}>|array<string, int>>
     */
    private function parts(array $said): array
    {
        $parts = [];
        $most = 0;

        foreach ($this->measures->all as $key => $m) {
            $bands = is_array($said[$key] ?? null) ? array_values($said[$key]) : [];

            if ($bands === []) {
                continue;
            }

            $kept = [];
            $before = null;

            foreach ($bands as $i => $b) {
                $last = $i === count($bands) - 1;
                $to = $last ? null : $this->number(is_array($b) ? $b['to'] ?? null : null);
                $points = $this->points(is_array($b) ? $b['points'] ?? null : null, $key);
                $last || ($to !== null && $to >= $m['min'] && $to <= $m['max'] && ($before === null || $to > $before)) || throw ValidationException::withMessages(["parts.{$key}" => "Write numbers that go up, between {$m['min']} and {$m['max']}."]);
                $before = $to;
                $kept[] = ['to' => $to, 'points' => $points];
                $most = max($most, $points);
            }

            count($kept) >= 2 || throw ValidationException::withMessages(["parts.{$key}" => 'Write at least two lines, or take this value out.']);
            $parts[$key] = $kept;
        }

        foreach (['awake' => array_keys($this->measures->awake), 'air' => ['room', 'extra']] as $key => $words) {
            if (! is_array($said[$key] ?? null) || $said[$key] === []) {
                continue;
            }

            $parts[$key] = [];

            foreach ($words as $w) {
                $parts[$key][$w] = $this->points($said[$key][$w] ?? null, $key);
            }

            $most = max([$most, ...array_values($parts[$key])]);
        }

        $most > 0 || throw ValidationException::withMessages(['parts' => 'Write points for at least one value.']);

        return $parts;
    }

    /**
     * @param  list<array{from: int, one: ?int, again: int, call: string, words: string}>  $steps
     * @return list<array{from: int, one: ?int, again: int, call: string, words: string}>
     */
    private function steps(array $steps): array
    {
        ($steps[0]['from'] ?? -1) === 0 || throw ValidationException::withMessages(['steps' => 'The first line has to begin with 0.']);

        foreach ($steps as $i => $s) {
            $i > 0 && $s['from'] <= $steps[$i - 1]['from'] && throw ValidationException::withMessages(["steps.{$i}.from" => 'Each line has to begin higher than the one before.']);
            isset($this->rules->nurse['every'][$s['again']]) || throw ValidationException::withMessages(["steps.{$i}.again" => 'Choose how often.']);
            WardSetDesk::noDose($s['words']);
        }

        return $steps;
    }

    private function number(mixed $typed): int|float|null
    {
        $text = is_scalar($typed) ? str_replace(',', '.', trim((string) $typed)) : '';

        return preg_match('/^\d{1,3}(\.\d)?$/', $text) === 1 ? (str_contains($text, '.') ? (float) $text : (int) $text) : null;
    }

    private function points(mixed $typed, string $key): int
    {
        return is_scalar($typed) && preg_match('/^\d{1,2}$/', trim((string) $typed)) === 1 && (int) $typed <= $this->rules->nurse['mostPoints'] ? (int) $typed : throw ValidationException::withMessages(["parts.{$key}" => "Write points from 0 to {$this->rules->nurse['mostPoints']} in each line."]);
    }
}
