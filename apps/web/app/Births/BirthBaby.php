<?php

declare(strict_types=1);

namespace App\Births;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * One baby of a birth. When it lives, it has an own file.
 *
 * @property string $id
 * @property string $birth_id
 * @property ?string $patient_id
 * @property int $position
 * @property array{name: string, sex: string, weight: ?int, length: ?int, head: ?int, apgar: list<?int>, died: ?string, words: string} $about
 */
final class BirthBaby extends Model
{
    use BelongsToCentre, HasUuids;

    protected $fillable = ['birth_id', 'patient_id', 'position', 'about'];

    protected function casts(): array
    {
        return ['about' => LockedByCentre::class, 'position' => 'integer'];
    }
}
