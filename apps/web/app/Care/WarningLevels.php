<?php

declare(strict_types=1);

namespace App\Care;

use App\Activity\ActivityLog;
use App\Identity\HqMember;
use Illuminate\Support\Facades\DB;

/**
 * Levels at which a value gets a sign. They come from packages/domain/warning-levels.json and are off,
 * until HQ writes down which doctor approved exactly these numbers. We never judge a value ourselves.
 *
 * @phpstan-type Levels array{key: string, version: string, title: string, source: string, link: string, fromAge: int, limits: list<string>, words: array<string, string>, bands: array<string, list<array{to: int|float|null, points: int}>>, awake: array<string, int>}
 */
final class WarningLevels
{
    /** In place of the number of a doctor: somebody tries the levels out with made-up patients. */
    public const string TEST = 'TEST';

    /** @var Levels */
    public readonly array $levels;

    private readonly string $fingerprint;

    public function __construct(string $file, private readonly ActivityLog $log)
    {
        $text = (string) file_get_contents($file);
        /** @var Levels $levels */
        $levels = json_decode($text, true, flags: JSON_THROW_ON_ERROR);
        $this->levels = $levels;
        $this->fingerprint = hash('sha256', json_encode($levels, JSON_THROW_ON_ERROR));
    }

    /** @return ?array{doctor: string, registration: string, note: ?string, by: string, at: string, test: bool} */
    public function approval(): ?array
    {
        $last = DB::table('level_approvals as a')->join('hq_members as m', 'm.id', '=', 'a.hq_member_id')->where('a.fingerprint', $this->fingerprint)->orderByDesc('a.id')->first(['a.*', 'm.name as by']);

        // A tester is not a doctor. Outside a test system their yes does not count.
        $test = $last !== null && $last->registration === self::TEST;

        return $last === null || ! $last->approved || ($test && ! self::isTestSystem()) ? null : ['test' => $test, 'doctor' => (string) $last->doctor, 'registration' => (string) $last->registration, 'note' => $last->note, 'by' => (string) $last->by, 'at' => substr((string) $last->created_at, 0, 10)];
    }

    public function approve(string $doctor, string $registration, string $note, HqMember $by): void
    {
        $this->write(true, $by, ['doctor' => $doctor, 'registration' => $registration, 'note' => $note]);
        $this->log->hq($by, 'levels.approved', ['version' => $this->levels['version'], 'doctor' => $doctor]);
    }

    public static function isTestSystem(): bool
    {
        return config()->boolean('platform.demo') && ! app()->isProduction();
    }

    public function stop(string $note, HqMember $by): void
    {
        $this->write(false, $by, ['note' => $note]);
        $this->log->hq($by, 'levels.stopped', ['version' => $this->levels['version']]);
    }

    /**
     * Why no level is used for this person, or null when they are used.
     * "ask": pregnancy is not answered.
     *
     * @param  array<string, int|float|string>  $values
     */
    public function silentBecause(int $age, string $sex, array $values): ?string
    {
        return match (true) {
            $this->approval() === null => 'off',
            $age < $this->levels['fromAge'] => 'child',
            ($values['pregnant'] ?? '') === 'yes' => 'pregnant',
            self::asksPregnancy($age, $sex) && ! isset($values['pregnant']) => 'ask',
            default => null,
        };
    }

    public static function asksPregnancy(int $age, string $sex): bool
    {
        return $sex !== 'male' && $age >= 12 && $age <= 55;
    }

    /**
     * The points of each value that is outside. No sum: that would be a score, and it is not ours to make.
     *
     * @param  array<string, int|float|string>  $values
     * @return ?array{version: string, points: array<string, int>}
     */
    public function look(int $age, string $sex, array $values): ?array
    {
        if ($this->silentBecause($age, $sex, $values) !== null) {
            return null;
        }

        $points = [];

        foreach ($this->levels['bands'] as $key => $bands) {
            foreach (isset($values[$key]) ? $bands : [] as $band) {
                if ($band['to'] === null || (float) $values[$key] <= $band['to']) {
                    $points[$key] = $band['points'];
                    break;
                }
            }
        }

        if (isset($values['awake'])) {
            $points['awake'] = $this->levels['awake'][(string) $values['awake']] ?? 0;
        }

        return ['version' => $this->levels['version'], 'points' => array_filter($points)];
    }

    /** @param  array<string, string>  $more */
    private function write(bool $approved, HqMember $by, array $more): void
    {
        DB::table('level_approvals')->insert(['fingerprint' => $this->fingerprint, 'version' => $this->levels['version'], 'approved' => $approved, 'hq_member_id' => $by->id, 'created_at' => now(), ...$more]);
    }
}
