<?php

declare(strict_types=1);

namespace App\Push;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A phone where somebody wants notifications. It goes away with the sign-in on that phone.
 *
 * @property string $id
 * @property string $account_id
 * @property int $token_id
 * @property string $app
 * @property string $address
 * @property list<string> $off
 * @property bool $quiet
 */
final class PushPhone extends Model
{
    use HasUuids;

    protected $fillable = ['account_id', 'token_id', 'app', 'address', 'address_index', 'off', 'quiet'];

    protected $hidden = ['address', 'address_index'];

    protected function casts(): array
    {
        return ['address' => 'encrypted', 'off' => 'array', 'quiet' => 'boolean', 'token_id' => 'integer'];
    }
}
