<?php

declare(strict_types=1);

namespace App\CellSetup;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * What a new cell shall be. What was written never changes: a mistake is taken back and written anew.
 *
 * @property string $id
 * @property string $name
 * @property string $title
 * @property string $address
 * @property string $country
 * @property string $place
 * @property bool $test
 * @property string $person
 * @property string $phone
 * @property string $made_id
 * @property string $made_by
 * @property Carbon $created_at
 * @property ?string $yes_by
 * @property ?Carbon $yes_at
 * @property ?string $code_hash
 * @property ?Carbon $code_until
 * @property ?string $secret
 * @property ?string $taken_mark
 * @property ?Carbon $taken_at
 * @property ?Carbon $off_at
 */
final class CellPlan extends Model
{
    use HasUuids;

    public const ?string UPDATED_AT = null;

    protected $fillable = ['name', 'title', 'address', 'country', 'place', 'test', 'person', 'phone', 'made_id', 'made_by', 'yes_id', 'yes_by', 'yes_at', 'code_hash', 'code_until', 'secret', 'taken_mark', 'taken_at', 'off_at', 'off_by', 'off_why'];

    protected $hidden = ['secret', 'code_hash', 'taken_mark', 'phone', 'person'];

    protected $attributes = ['test' => false, 'yes_by' => null, 'yes_at' => null, 'code_hash' => null, 'code_until' => null, 'secret' => null, 'taken_mark' => null, 'taken_at' => null, 'off_at' => null];

    protected function casts(): array
    {
        return ['person' => 'encrypted', 'phone' => 'encrypted', 'secret' => 'encrypted', 'test' => 'boolean', 'created_at' => 'datetime', 'yes_at' => 'datetime', 'code_until' => 'datetime', 'taken_at' => 'datetime', 'off_at' => 'datetime'];
    }
}
