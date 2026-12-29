<?php

declare(strict_types=1);

namespace App\Wards;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $plan_id
 * @property string $paper_id
 * @property bool $answer
 * @property string $by
 * @property ?string $written_by Null: in the own account
 * @property Carbon $created_at
 */
final class StayAnswer extends Model
{
    use BelongsToCentre;

    public const ?string UPDATED_AT = null;

    protected $fillable = ['plan_id', 'paper_id', 'answer', 'by', 'written_by'];

    protected function casts(): array
    {
        return ['answer' => 'boolean', 'by' => LockedByCentre::class];
    }
}
