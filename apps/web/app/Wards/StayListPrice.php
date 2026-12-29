<?php

declare(strict_types=1);

namespace App\Wards;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * One price in a list.
 *
 * @property string $id
 * @property string $list_id
 * @property string $item_id
 * @property int $cents
 */
final class StayListPrice extends Model
{
    use BelongsToCentre, HasUuids;

    protected $fillable = ['list_id', 'item_id', 'cents'];

    public $timestamps = false;

    protected function casts(): array
    {
        return ['cents' => 'integer'];
    }
}
