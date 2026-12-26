<?php

declare(strict_types=1);

namespace App\Eyes;

use App\Specialists\SpecialistRules;

/**
 * Looks for typing mistakes in an eye test. It says "look again", never what somebody needs.
 *
 * @phpstan-import-type Eye from EyeTest
 */
final readonly class EyeRules
{
    /** Two numbers behind the point, and a sign in front of all but zero. */
    public const string POWER = '/^(?:0\.00|[+-](?!0\.00)[0-9]{1,2}\.(?:00|25|50|75))$/';

    /** @var array<string, mixed> */
    public array $eyes;

    public function __construct(SpecialistRules $rules)
    {
        $this->eyes = $rules->eyes;
    }

    /**
     * What cannot be.
     *
     * @param  array{right: Eye, left: Eye, ...}  $body
     * @return array<string, string>
     */
    public function mistakes(array $body): array
    {
        $wrong = [];

        foreach (['right', 'left'] as $side) {
            $e = $body[$side];
            $say = function (string $part, string $words) use (&$wrong, $side): void {
                $wrong["{$side}.{$part}"] ??= $words;
            };

            foreach (['sphere' => $this->eyes['sphere'], 'cylinder' => $this->eyes['cylinder']] as $part => $most) {
                match (true) {
                    $e[$part] === '' => null,
                    preg_match(self::POWER, $e[$part]) !== 1 => $say($part, 'Choose + or −, and type it in steps of a quarter, like 1.25.'),
                    abs((float) $e[$part]) > $most => $say($part, "Not more than {$most}. Look at the point."),
                    default => null,
                };
            }

            [$cylinder, $axis] = [(float) $e['cylinder'], $e['axis']];
            $cylinder !== 0.0 && $axis === '' && $say('axis', 'A cylinder needs an axis from 1 to 180.');
            $cylinder === 0.0 && $axis !== '' && $say('axis', 'An axis without a cylinder means nothing. Take one of the two out, or add the other.');
            $axis !== '' && (preg_match('/^[0-9]{1,3}$/', $axis) !== 1 || (int) $axis < 1 || (int) $axis > 180) && $say('axis', 'The axis goes from 1 to 180.');
            $cylinder !== 0.0 && $e['sphere'] === '' && $say('sphere', 'Type 0 when there is only a cylinder.');

            if ($e['add'] !== '') {
                [$least, $most] = $this->eyes['add'];
                (preg_match(self::POWER, $e['add']) !== 1 || (float) $e['add'] < $least || (float) $e['add'] > $most) && $say('add', "For near you add from {$least} to {$most}, always with +.");
                $e['sphere'] === '' && $say('sphere', 'Type the strength for far too.');
            }

            foreach (['half', 'height'] as $part) {
                [$least, $most] = $this->eyes[$part];
                $e[$part] !== '' && (preg_match('/^[0-9]{1,2}(?:\.[05])?$/', $e[$part]) !== 1 || (float) $e[$part] < $least || (float) $e[$part] > $most) && $say($part, "From {$least} to {$most} mm, in halves.");
            }

            foreach (['plain', 'best'] as $part) {
                $e[$part] !== '' && ! in_array($e[$part], $this->eyes['sight'], true) && $say($part, 'Choose from the list.');
            }
        }

        return $wrong;
    }

    /**
     * What is possible, and often a slip of the finger. These limits are our own choice.
     *
     * @param  array{right: Eye, left: Eye, ...}  $body
     * @param  ?array{right: Eye, left: Eye, ...}  $before
     * @return list<string>
     */
    public function doubts(array $body, ?array $before): array
    {
        ['right' => $r, 'left' => $l] = $body;
        $doubts = [];
        (float) $r['sphere'] * (float) $l['sphere'] < 0 && $doubts[] = "One eye is plus and the other is minus: right {$r['sphere']}, left {$l['sphere']}.";
        (float) $r['cylinder'] * (float) $l['cylinder'] < 0 && $doubts[] = "The cylinder is written with plus for one eye and with minus for the other: right {$r['cylinder']}, left {$l['cylinder']}.";
        $r['add'] !== $l['add'] && $doubts[] = 'The strength for near is not the same in both eyes: right '.($r['add'] ?: 'none').', left '.($l['add'] ?: 'none').'.';
        $r['half'] !== '' && $l['half'] !== '' && abs((float) $r['half'] - (float) $l['half']) >= $this->eyes['asks']['halfApart'] && $doubts[] = "The two halves of the pupil distance are far apart: {$r['half']} and {$l['half']} mm.";

        foreach (['right' => $r, 'left' => $l] as $side => $e) {
            if ($before === null || $before[$side]['sphere'] === '' || $e['sphere'] === '') {
                continue;
            }

            // Compared by the middle strength, so the other way of writing a cylinder raises no question.
            $middle = fn (array $x): float => (float) $x['sphere'] + (float) $x['cylinder'] / 2;
            abs($middle($e) - $middle($before[$side])) >= $this->eyes['asks']['change'] && $doubts[] = "The {$side} eye is very different from the test before: {$before[$side]['sphere']} then, {$e['sphere']} now.";
        }

        return $doubts;
    }
}
