<?php

declare(strict_types=1);

namespace App\Identity;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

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

    /** From this age a child can agree to treatment alone (Children's Act 38 of 2005, section 129). A lawyer still has to confirm how we use it. */
    public const int OWN_SECRETS_FROM = 12;

    protected $fillable = ['first_name', 'last_name', 'birth_date', 'relation'];

    public function isAdult(): bool
    {
        return Carbon::parse($this->birth_date)->age >= 18;
    }

    /** What a centre writes about this person is not for the account of somebody else. */
    public function keepsSecrets(): bool
    {
        return $this->relation !== 'self' && Carbon::parse($this->birth_date)->age >= self::OWN_SECRETS_FROM;
    }

    protected function casts(): array
    {
        return ['first_name' => 'encrypted', 'last_name' => 'encrypted', 'birth_date' => 'encrypted'];
    }
}
