<?php

declare(strict_types=1);

namespace App\Support;

use App\Access\Ability;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Updates\Updates;

/** Which short films fit to this person. Nobody sees one about a page that is not in the own menu. See packages/domain/films.json. */
final readonly class Films
{
    public function __construct(private string $file, private Updates $updates) {}

    /** @return list<string> */
    public function for(Centre $centre, StaffMember $me): array
    {
        /** @var array{films: list<array{key: string, needs: ?string, can: string}>} $data */
        $data = json_decode((string) file_get_contents($this->file), true, flags: JSON_THROW_ON_ERROR);
        $may = fn (string $can): bool => $me->may(match ($can) {
            'order' => Ability::OrderTests, 'take' => Ability::TakeSamples, 'register' => Ability::RegisterPatients, default => Ability::ManageTeam,
        });

        return array_values(array_map(fn (array $f): string => $f['key'], array_filter($data['films'], fn (array $f): bool => $may($f['can']) && ($f['needs'] === null || $this->updates->has($f['needs'], $centre)))));
    }
}
