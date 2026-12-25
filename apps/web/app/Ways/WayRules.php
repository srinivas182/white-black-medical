<?php

declare(strict_types=1);

namespace App\Ways;

use App\Access\Ability;
use App\Centres\StaffMember;
use App\Refusal;

/**
 * Ready steps, and what a centre may change about them. In packages/domain/way.json.
 *
 * @phpstan-import-type Step from WayVersion
 *
 * @phpstan-type Ready array{key: string, title: string, note: string, parts: list<string>, who: string, locked?: bool, why?: string, asks?: string, follows?: list<string>, proof?: string, money?: bool, sign?: string, answers?: array<string, string>, words?: string}
 */
final readonly class WayRules
{
    /** @var array{rules: array<string, int>, parts: list<array{key: string, title: string}>, who: list<array{key: string, title: string, roles: list<string>}>, steps: list<Ready>} */
    private array $data;

    /** @var array<string, Ready> */
    public array $ready;

    /** @var list<string> */
    public array $parts;

    public function __construct(string $file)
    {
        $this->data = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        $this->ready = array_column($this->data['steps'], null, 'key');
        $this->parts = array_column($this->data['parts'], 'key');
    }

    public function number(string $key): int
    {
        return $this->data['rules'][$key];
    }

    /** @return list<string> */
    public function who(): array
    {
        return array_column($this->data['who'], 'key');
    }

    public function whoTitle(string $key): string
    {
        return array_column($this->data['who'], 'title', 'key')[$key] ?? $key;
    }

    public function isLocked(?string $key): bool
    {
        return $key !== null && ($this->ready[$key]['locked'] ?? false);
    }

    /** Care people can also do what the desk does. The desk never does what belongs to care. */
    public function mayDo(StaffMember $me, string $who): bool
    {
        $care = $me->may(Ability::GiveCare);

        return match ($who) {
            'any' => true, 'care' => $care,
            'desk' => $care || $me->may(Ability::RegisterPatients),
            default => array_intersect($me->roles, array_column($this->data['who'], 'roles', 'key')[$who] ?? []) !== [],
        };
    }

    /**
     * Makes a clean list from what the screen sent, in the order of the visit, or says what is wrong.
     *
     * @param  list<array<string, mixed>>  $raw
     * @return list<Step>
     */
    public function clean(array $raw): array
    {
        if (count($raw) > $this->number('mostSteps')) {
            throw new Refusal("A way can have {$this->number('mostSteps')} steps. More than that nobody follows.");
        }

        $steps = [];

        foreach ($this->parts as $part) {
            foreach ($raw as $step) {
                ($step['part'] ?? '') === $part && $steps[] = $this->one($step, $part);
            }
        }

        $ids = array_column($steps, 'id');

        if (count($ids) !== count(array_unique($ids))) {
            throw new Refusal('One step is in the list twice. Take one of them out.');
        }

        $this->mustHold($ids);

        return $steps;
    }

    /**
     * @param  array<string, mixed>  $step
     * @return Step
     */
    private function one(array $step, string $part): array
    {
        $key = is_string($step['key'] ?? null) ? $step['key'] : null;
        $ready = $key === null ? null : ($this->ready[$key] ?? throw new Refusal('We do not know this step any more. Take it out.'));
        $title = $ready['title'] ?? trim((string) ($step['title'] ?? ''));

        if ($title === '') {
            throw new Refusal('Give each own step a name.');
        }

        if ($ready !== null && ! in_array($part, $ready['parts'], true)) {
            throw new Refusal("\"{$title}\" cannot stand there.");
        }

        $minutes = isset($step['minutes']) ? (int) $step['minutes'] : null;

        if ($minutes !== null && ($minutes < $this->number('leastMinutes') || $minutes > $this->number('mostMinutes'))) {
            throw new Refusal("The time for \"{$title}\" is between {$this->number('leastMinutes')} and {$this->number('mostMinutes')} minutes.");
        }

        $proof = isset($ready['proof']);

        return [
            'id' => $key ?? (string) $step['id'], 'key' => $key, 'title' => $title, 'note' => $ready['note'] ?? trim((string) ($step['note'] ?? '')), 'part' => $part,
            // Who gives care stays fixed for the ready steps: a receptionist cannot ask about allergies.
            'who' => $ready['who'] ?? (string) $step['who'],
            'must' => $this->isLocked($key) || (bool) ($step['must'] ?? true),
            // What is done by itself has nothing to sign.
            'sign' => ! $proof && (($ready['sign'] ?? null) === 'patient' || (bool) ($step['sign'] ?? false)), 'minutes' => $minutes,
            'place' => ! $proof && (bool) ($step['place'] ?? false), 'photo' => $proof ? 'none' : (string) ($step['photo'] ?? 'none'),
        ];
    }

    /** @param  list<string>  $ids */
    private function mustHold(array $ids): void
    {
        foreach ($this->ready as $key => $ready) {
            if (! ($ready['locked'] ?? false)) {
                continue;
            }

            if (! in_array($key, $ids, true)) {
                throw new Refusal("\"{$ready['title']}\" has to stay. {$ready['why']}");
            }

            foreach ($ready['follows'] ?? [] as $before) {
                if (array_search($before, $ids, true) > array_search($key, $ids, true)) {
                    throw new Refusal("\"{$ready['title']}\" comes after \"{$this->ready[$before]['title']}\".");
                }
            }
        }

        // Before anybody touches or asks the patient.
        foreach (array_slice($ids, 0, (int) array_search('identity', $ids, true)) as $id) {
            if (isset($this->ready[$id])) {
                throw new Refusal('"Who is it?" comes before all other ready steps.');
            }
        }
    }
}
