<?php

declare(strict_types=1);

namespace App\Imaging;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One kind of picture that this centre makes.
 *
 * @property string $id
 * @property string $name
 * @property string $kind
 * @property int $minutes
 * @property string $prepare
 * @property bool $sided
 * @property bool $womb
 * @property list<string> $asks
 * @property ?float $level
 * @property string $level_from
 * @property bool $active
 * @property string $written_by
 * @property ?Carbon $created_at
 */
final class ImageExam extends Model
{
    use BelongsToCentre, HasUuids;

    protected $fillable = ['name', 'kind', 'minutes', 'prepare', 'sided', 'womb', 'asks', 'level', 'level_from', 'active', 'written_by'];

    protected $attributes = ['asks' => '[]', 'level' => null, 'level_from' => '', 'prepare' => '', 'active' => true];

    protected function casts(): array
    {
        return ['minutes' => 'integer', 'sided' => 'boolean', 'womb' => 'boolean', 'asks' => 'array', 'level' => 'float', 'active' => 'boolean'];
    }
}
