<?php

declare(strict_types=1);

namespace App\Privacy;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Something that happened with an account. Only added, never changed.
 *
 * @property int $id
 * @property string $action
 * @property array<string, string> $details
 * @property Carbon $created_at
 */
final class AccountEvent extends Model
{
    public const null UPDATED_AT = null;

    protected $fillable = ['account_id', 'action', 'details'];

    protected function casts(): array
    {
        return ['details' => 'encrypted:array'];
    }
}
