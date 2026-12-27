<?php

declare(strict_types=1);

namespace App\Claims;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A list of codes that the centre has loaded, with where it comes from. The codes lie on the disk in one packed file.
 *
 * @property string $id
 * @property string $title
 * @property string $source
 * @property string $path
 * @property int $rows
 * @property array<string, string> $columns
 * @property list<array{code: string, words: string}> $sample
 * @property string $state look, on or old
 * @property string $loaded_by
 * @property Carbon $created_at
 */
final class CodeList extends Model
{
    use BelongsToCentre, HasUuids;

    protected $fillable = ['title', 'source', 'path', 'rows', 'columns', 'sample', 'state', 'loaded_by'];

    protected function casts(): array
    {
        return ['columns' => 'array', 'sample' => 'array', 'rows' => 'integer'];
    }
}
