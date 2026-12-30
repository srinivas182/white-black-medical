<?php

declare(strict_types=1);

namespace App\LocalLab;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * What the names, words and units of one other laboratory mean here. Somebody has said it once.
 *
 * @property string $id
 * @property string $lab_id
 * @property array<string, string> $names
 */
final class OutsideNames extends Model
{
    use BelongsToCentre, HasUuids;

    protected $table = 'outside_names';

    protected $fillable = ['lab_id', 'names'];

    protected function casts(): array
    {
        return ['names' => 'array'];
    }
}
