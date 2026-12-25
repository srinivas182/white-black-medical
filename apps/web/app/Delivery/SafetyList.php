<?php

declare(strict_types=1);

namespace App\Delivery;

use App\Refusal;
use App\Safety\NoticeDesk;

/** The same questions for a new machine and for one that was repaired. */
final readonly class SafetyList
{
    public function __construct(private DeliveryRules $rules) {}

    /**
     * @param  array{serial: string, checks: array<string, string>, reading: string, words: string, name: string, late: bool}  $said
     * @return array{serial: string, checks: array<string, string>, unsafe: bool, problems: list<string>}
     */
    public function read(bool $radiation, ?string $sent, array $said): array
    {
        $checks = [];

        foreach ($this->rules->checks($radiation) as $check) {
            $answer = $said['checks'][$check['key']] ?? throw new Refusal("Answer this one too: {$check['title']}.");

            if ($answer === 'not' && $check['must']) {
                throw new Refusal("This one is always needed: {$check['title']}.");
            }

            $checks[$check['key']] = $answer;
        }

        $serial = trim($said['serial']);

        if ($serial === '') {
            throw new Refusal('Type the serial number that stands on the machine.');
        }

        if (($checks['measures'] ?? '') === 'ok' && $said['reading'] === '') {
            throw new Refusal('Write both numbers down: of the machine, and of the tested device.');
        }

        $unsafe = in_array('no', $checks, true);
        $problems = [];

        if ($sent !== null && $sent !== '' && NoticeDesk::plain($serial) !== NoticeDesk::plain($sent)) {
            $said['late'] || throw new Refusal("We expect number {$sent}. Look at the plate again. If it really is another machine, stop and call your manager.");
            $problems[] = "The machine has number {$serial}, but it should be {$sent}";
        }

        if ($unsafe && $said['words'] === '') {
            throw new Refusal('Say what is wrong, so the next person knows.');
        }

        if (! $unsafe && $said['name'] === '') {
            throw new Refusal('Type who you showed it to.');
        }

        return ['serial' => $serial, 'checks' => $checks, 'unsafe' => $unsafe, 'problems' => $problems];
    }
}
