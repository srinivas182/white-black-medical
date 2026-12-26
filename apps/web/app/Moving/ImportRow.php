<?php

declare(strict_types=1);

namespace App\Moving;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $import_id
 * @property int $line
 * @property ?list<string> $raw
 * @property ?array<string, mixed> $person
 * @property string $state new, ok, error, maybe, same, saved, left, kept or undone
 * @property list<string> $words
 * @property bool $take
 * @property ?string $patient_id
 */
final class ImportRow extends Model
{
    use BelongsToCentre, HasUuids;

    public $timestamps = false;

    protected $table = 'patient_import_rows';

    protected $fillable = ['import_id', 'line', 'raw', 'person', 'state', 'words', 'take', 'patient_id'];

    protected $attributes = ['state' => 'new', 'words' => '[]', 'take' => false, 'person' => null, 'patient_id' => null];

    protected function casts(): array
    {
        return ['raw' => LockedByCentre::class, 'person' => LockedByCentre::class, 'words' => 'array', 'take' => 'boolean', 'line' => 'integer'];
    }
}
