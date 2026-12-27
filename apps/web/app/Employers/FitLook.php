<?php

declare(strict_types=1);

namespace App\Employers;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $paper_id
 * @property string $person_id
 * @property string $person
 * @property string $day
 * @property Carbon $created_at
 */
final class FitLook extends Model
{
    use BelongsToCentre;

    public const UPDATED_AT = null;

    protected $table = 'fit_looks';

    protected $fillable = ['paper_id', 'person_id', 'person', 'day'];

    protected function casts(): array
    {
        return ['person' => LockedByCentre::class];
    }
}
