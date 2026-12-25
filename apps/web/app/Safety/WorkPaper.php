<?php

declare(strict_types=1);

namespace App\Safety;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A registration, licence or certificate that ends.
 *
 * @property string $id
 * @property ?string $staff_member_id Null: of the centre itself
 * @property string $kind
 * @property ?string $title
 * @property string $number
 * @property string $ends_on
 * @property ?int $reminded
 * @property bool $gone
 */
final class WorkPaper extends Model
{
    use BelongsToCentre, HasUuids;

    protected $fillable = ['staff_member_id', 'kind', 'title', 'number', 'ends_on', 'reminded', 'gone'];

    protected $attributes = ['staff_member_id' => null, 'title' => null, 'reminded' => null, 'gone' => false];

    protected function casts(): array
    {
        return ['number' => LockedByCentre::class, 'reminded' => 'integer', 'gone' => 'boolean'];
    }
}
