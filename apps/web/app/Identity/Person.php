<?php

declare(strict_types=1);

namespace App\Identity;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $account_id
 * @property string $first_name
 * @property string $last_name
 * @property string $birth_date
 * @property string $relation self, child, parent, partner or other
 */
final class Person extends Model
{
    use HasUuids;

    protected $fillable = ['first_name', 'last_name', 'birth_date', 'relation'];

    protected function casts(): array
    {
        return ['first_name' => 'encrypted', 'last_name' => 'encrypted', 'birth_date' => 'encrypted'];
    }
}
