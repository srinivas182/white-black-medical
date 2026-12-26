<?php

declare(strict_types=1);

namespace App\Quality;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * What somebody looks at on a round. The centre writes the lines.
 *
 * @property string $id
 * @property string $name
 * @property string $kind ticks or hands
 * @property list<array{key: string, text: string}> $lines
 * @property int $every
 * @property bool $active
 */
final class CheckList extends Model
{
    use BelongsToCentre, HasUuids;

    protected $table = 'quality_lists';

    protected $fillable = ['name', 'kind', 'lines', 'every', 'active'];

    protected $attributes = ['active' => true];

    protected function casts(): array
    {
        return ['lines' => 'array', 'every' => 'integer', 'active' => 'boolean'];
    }
}
