<?php

declare(strict_types=1);

namespace App\Agents;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Somebody who tells practices about us, and gets a commission from HQ when such a centre has paid for its package.
 *
 * @property string $id
 * @property string $account_id
 * @property string $name
 * @property string $phone
 * @property string $town
 * @property string $country
 * @property string $code
 * @property ?string $parent_id The agent who brought this one
 * @property Carbon $created_at
 * @property Carbon $agreed_at
 * @property ?array{holder: string, bank: string, branch: string, account: string} $bank
 * @property ?Carbon $bank_at
 * @property ?Carbon $off_at
 * @property ?string $off_by
 * @property ?string $off_why
 */
final class Agent extends Model
{
    use HasUuids;

    public const ?string UPDATED_AT = null;

    protected $fillable = ['account_id', 'name', 'phone', 'town', 'country', 'code', 'parent_id', 'agreed_at', 'bank', 'bank_at', 'off_at', 'off_by', 'off_why'];

    protected $attributes = ['parent_id' => null, 'bank' => null, 'bank_at' => null, 'off_at' => null, 'off_by' => null, 'off_why' => null];

    protected $hidden = ['bank'];

    /** A new account waits some days, so a thief of a phone does not get the next payment. The first one waits too. */
    public function bankReady(int $days): bool
    {
        return $this->bank !== null && $this->bank_at !== null && $this->bank_at->copy()->addDays($days)->isPast();
    }

    protected function casts(): array
    {
        return ['name' => 'encrypted', 'phone' => 'encrypted', 'bank' => 'encrypted:array', 'bank_at' => 'datetime', 'agreed_at' => 'datetime', 'created_at' => 'datetime', 'off_at' => 'datetime'];
    }
}
