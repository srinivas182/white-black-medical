<?php

declare(strict_types=1);

namespace App\Teaching;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Who helps colleagues with the program. One in each centre, and only with an own yes.
 *
 * @property string $id
 * @property string $centre_id
 * @property string $staff_member_id
 * @property string $asked_by
 * @property string $state asked, yes, no or over
 * @property ?Carbon $since
 */
final class Champion extends Model
{
    use BelongsToCentre, HasUuids;

    protected $table = 'champions';

    protected $fillable = ['staff_member_id', 'asked_by', 'state', 'since'];

    protected function casts(): array
    {
        return ['since' => 'datetime'];
    }
}
