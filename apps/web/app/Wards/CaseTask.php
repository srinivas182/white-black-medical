<?php

declare(strict_types=1);

namespace App\Wards;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * What a doctor has to deliver for the medical aid. The doctor finds it under Follow-up.
 *
 * @property string $id
 * @property string $stay_id
 * @property string $follow_id
 * @property string $words
 * @property string $made_by
 * @property string $key
 * @property Carbon $created_at
 */
final class CaseTask extends Model
{
    use BelongsToCentre, HasUuids;

    public const ?string UPDATED_AT = null;

    protected $fillable = ['stay_id', 'follow_id', 'words', 'made_by', 'key'];

    protected function casts(): array
    {
        return ['words' => LockedByCentre::class];
    }
}
