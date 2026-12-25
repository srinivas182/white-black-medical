<?php

declare(strict_types=1);

namespace App\Shelf;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A cupboard, a room, a fridge.
 *
 * @property string $id
 * @property string $name
 */
final class ShelfPlace extends Model
{
    use BelongsToCentre, HasUuids;

    protected $table = 'shelf_places';

    protected $fillable = ['name'];
}
