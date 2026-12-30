<?php

declare(strict_types=1);

namespace App\Shelf;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Something that a centre keeps, in its own words.
 *
 * @property string $id
 * @property string $name
 * @property string $strength
 * @property string $unit
 * @property ?string $schedule Null: not a medicine
 * @property bool $book Stands in the book for controlled medicines
 * @property ?string $product_id
 * @property ?string $code
 * @property int $least
 * @property bool $off
 * @property ?string $side left or right: made for this side only
 */
final class ShelfItem extends Model
{
    use BelongsToCentre, HasUuids;

    protected $table = 'shelf_items';

    protected $fillable = ['name', 'strength', 'unit', 'schedule', 'book', 'product_id', 'code', 'least', 'off', 'side'];

    protected $attributes = ['strength' => '', 'schedule' => null, 'book' => false, 'product_id' => null, 'code' => null, 'least' => 0, 'off' => false, 'side' => null];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['book' => 'boolean', 'least' => 'integer', 'off' => 'boolean'];
    }

    public function title(): string
    {
        return trim("{$this->name} {$this->strength}");
    }
}
