<?php

declare(strict_types=1);

namespace App\Claims;

use App\Scripts\Prescriber;

/** The numbers that stand on each claim. A doctor who has filled in the own numbers for prescriptions does not do it twice. */
final readonly class ClaimNumbers
{
    /** @return array{centre: string, people: array<string, array{practice: string, registration: string}>} */
    public function typed(): array
    {
        return ClaimSetup::query()->first()->numbers ?? ['centre' => '', 'people' => []];
    }

    /**
     * @param  list<string>  $people
     * @return array{centre: string, people: array<string, array{practice: string, registration: string}>}
     */
    public function of(array $people): array
    {
        $typed = $this->typed();
        $own = Prescriber::query()->whereIn('staff_member_id', $people)->get()->mapWithKeys(fn (Prescriber $p): array => [$p->staff_member_id => ['practice' => $p->details['practice'], 'registration' => $p->details['registration']]])->all();
        $numbers = [];

        foreach ($people as $id) {
            $mine = $typed['people'][$id] ?? ['practice' => '', 'registration' => ''];
            $numbers[$id] = ['practice' => $mine['practice'] !== '' ? $mine['practice'] : ($own[$id]['practice'] ?? ''), 'registration' => $mine['registration'] !== '' ? $mine['registration'] : ($own[$id]['registration'] ?? '')];
        }

        return ['centre' => $typed['centre'], 'people' => $numbers];
    }

    /** @param  array{centre: string, people: array<string, array{practice: string, registration: string}>}  $numbers */
    public function save(array $numbers): void
    {
        (ClaimSetup::query()->first() ?? new ClaimSetup)->fill(['numbers' => $numbers])->save();
    }
}
