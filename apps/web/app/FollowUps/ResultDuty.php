<?php

declare(strict_types=1);

namespace App\FollowUps;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Who is asked first about a result that cannot wait, when the person who ordered it cannot be reached. One row per centre.
 *
 * @property string $id
 * @property list<string> $people
 * @property string $changed_by
 */
final class ResultDuty extends Model
{
    use BelongsToCentre, HasUuids;

    protected $fillable = ['people', 'changed_by'];

    protected function casts(): array
    {
        return ['people' => 'array'];
    }
}
