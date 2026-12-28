<?php

declare(strict_types=1);

namespace App\Wards;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Somebody has looked who this is. Two things have to fit, or the person is written down as not known.
 *
 * @property string $id
 * @property string $stay_id
 * @property bool $known
 * @property bool $name_said
 * @property bool $born_said
 * @property ?string $document
 * @property string $told_by
 * @property ?string $words
 * @property string $checked_by
 * @property Carbon $created_at
 */
final class StayCheck extends Model
{
    use BelongsToCentre, HasUuids;

    public const ?string UPDATED_AT = null;

    protected $fillable = ['stay_id', 'known', 'name_said', 'born_said', 'document', 'told_by', 'words', 'checked_by', 'key'];

    protected function casts(): array
    {
        return ['known' => 'boolean', 'name_said' => 'boolean', 'born_said' => 'boolean', 'words' => LockedByCentre::class];
    }
}
