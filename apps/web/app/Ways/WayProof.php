<?php

declare(strict_types=1);

namespace App\Ways;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * What belongs to a step: a signature, a photo, a witness, a place.
 *
 * @property string $id
 * @property string $way_mark_id
 * @property ?array{name: string, as: string, text: string, lines: list<list<array{0: int, 1: int}>>} $signature
 * @property bool $photo
 * @property ?string $witness
 * @property ?array{lat: float, long: float, within: int} $spot
 */
final class WayProof extends Model
{
    use BelongsToCentre, HasUuids;

    protected $fillable = ['way_mark_id', 'signature', 'photo', 'witness', 'spot'];

    protected $attributes = ['signature' => null, 'photo' => false, 'witness' => null, 'spot' => null];

    protected function casts(): array
    {
        return ['signature' => LockedByCentre::class, 'witness' => LockedByCentre::class, 'spot' => LockedByCentre::class, 'photo' => 'boolean'];
    }

    public function path(): string
    {
        return "ways/{$this->getAttribute('centre_id')}/{$this->id}";
    }
}
