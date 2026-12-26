<?php

declare(strict_types=1);

namespace App\Quality;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * An infection that this centre watches. The centre chooses them and copies from the official list what has to be reported.
 *
 * @property string $id
 * @property string $name
 * @property int $least
 * @property int $days
 * @property int $report
 * @property bool $active
 */
final class InfectionKind extends Model
{
    use BelongsToCentre, HasUuids;

    protected $table = 'infection_kinds';

    protected $fillable = ['name', 'least', 'days', 'report', 'active'];

    protected $attributes = ['active' => true];

    protected function casts(): array
    {
        return ['least' => 'integer', 'days' => 'integer', 'report' => 'integer', 'active' => 'boolean'];
    }
}
