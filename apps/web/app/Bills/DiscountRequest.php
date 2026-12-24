<?php

declare(strict_types=1);

namespace App\Bills;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A bill with a discount above the limit waits here. No bill exists until somebody says yes.
 *
 * @property string $id
 * @property string $patient_id
 * @property array<string, mixed> $draft
 * @property string $state waiting, yes or no
 * @property string $asked_by
 * @property Carbon $created_at
 */
final class DiscountRequest extends Model
{
    use BelongsToCentre, HasUuids;

    protected $fillable = ['patient_id', 'draft', 'state', 'key', 'asked_by', 'decided_by'];

    protected $attributes = ['state' => 'waiting'];

    protected function casts(): array
    {
        return ['draft' => LockedByCentre::class];
    }
}
