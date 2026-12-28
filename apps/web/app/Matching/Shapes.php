<?php

declare(strict_types=1);

namespace App\Matching;

use App\Centres\StaffMember;
use App\Refusal;
use Closure;

/** Which column is what, for each kind of file. The centre says it once, and it is kept. */
final readonly class Shapes
{
    /** @param  list<string>  $names */
    public static function mark(array $names): string
    {
        return hash('sha256', implode('|', $names));
    }

    /**
     * @param  array<string, int>  $chosen  What the person says now. Empty: only what is kept
     * @param  string  $for  The row of names that the person has seen
     * @return Closure(list<string>): ?array<string, int>
     */
    public function known(string $kind, array $chosen, string $for, StaffMember $me): Closure
    {
        $kept = FileShape::query()->where('kind', $kind)->get()->mapWithKeys(fn (FileShape $s): array => [$s->mark => $s->columns])->all();

        return function (array $names) use ($kind, $chosen, $for, $me, $kept): ?array {
            $names = array_values(array_filter($names, is_string(...)));
            $mark = self::mark($names);

            return $chosen !== [] && $mark === $for ? $this->keep($kind, $mark, $chosen, $names, $me) : $kept[$mark] ?? null;
        };
    }

    /**
     * @param  array<string, int>  $chosen
     * @param  list<string>  $names
     * @return array<string, int>
     */
    private function keep(string $kind, string $mark, array $chosen, array $names, StaffMember $me): array
    {
        count($chosen) === count(array_unique($chosen)) || throw new Refusal('You chose one column twice.');
        max([0, ...array_values($chosen)]) < count($names) || throw new Refusal('This column is not in the file.');
        FileShape::query()->updateOrCreate(['kind' => $kind, 'mark' => $mark], ['columns' => $chosen, 'made_by' => $me->id]);

        return $chosen;
    }
}
