<?php

declare(strict_types=1);

namespace App\Booking;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * What the patient wrote before the visit. Only the care team reads it, the desk sees that it is there.
 *
 * @property string $visit_id
 * @property array{medicines: string, allergies: string, more: string} $health
 * @property Carbon $updated_at
 */
final class VisitForm extends Model
{
    use BelongsToCentre, HasUuids;

    protected $fillable = ['visit_id', 'health'];

    protected function casts(): array
    {
        return ['health' => LockedByCentre::class];
    }
}
