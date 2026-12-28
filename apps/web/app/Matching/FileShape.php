<?php

declare(strict_types=1);

namespace App\Matching;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Which column is what, chosen once by a person and kept.
 *
 * @property string $id
 * @property string $kind
 * @property string $mark
 * @property array<string, int> $columns
 */
final class FileShape extends Model
{
    use BelongsToCentre, HasUuids;

    protected $table = 'file_shapes';

    protected $fillable = ['kind', 'mark', 'columns', 'made_by'];

    protected function casts(): array
    {
        return ['columns' => 'array'];
    }
}
