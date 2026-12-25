<?php

declare(strict_types=1);

namespace App\Calls;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One message or photo. Only added, never changed.
 *
 * @property string $id
 * @property string $centre_id
 * @property string $call_id
 * @property ?string $staff_member_id
 * @property ?string $words
 * @property ?int $bytes
 * @property string $key
 * @property Carbon $created_at
 */
final class CallLine extends Model
{
    use BelongsToCentre, HasUuids;

    public const ?string UPDATED_AT = null;

    protected $fillable = ['call_id', 'staff_member_id', 'words', 'bytes', 'key'];

    protected $attributes = ['staff_member_id' => null, 'words' => null, 'bytes' => null];

    protected function casts(): array
    {
        return ['words' => LockedByCentre::class, 'bytes' => 'integer', 'created_at' => 'datetime'];
    }

    public function path(): string
    {
        return "calls/{$this->centre_id}/{$this->call_id}/{$this->id}";
    }
}
