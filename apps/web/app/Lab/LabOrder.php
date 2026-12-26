<?php

declare(strict_types=1);

namespace App\Lab;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * What somebody of the care team asked for. Each tube is a LabSample.
 *
 * @property string $id
 * @property int $number
 * @property string $patient_id
 * @property array{reason: string, prepare: list<string>, by: string, who: string} $about
 * @property bool $urgent
 * @property bool $in_app
 * @property string $ordered_by
 * @property Carbon $created_at
 */
final class LabOrder extends Model
{
    use BelongsToCentre, HasUuids;

    protected $table = 'lab_orders';

    protected $fillable = ['number', 'patient_id', 'about', 'urgent', 'in_app', 'ordered_by', 'key'];

    protected function casts(): array
    {
        return ['about' => LockedByCentre::class, 'urgent' => 'boolean', 'in_app' => 'boolean'];
    }
}
