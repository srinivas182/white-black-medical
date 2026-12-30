<?php

declare(strict_types=1);

namespace App\AfterHome;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * The medical report for the next doctor. After the signature only a new version changes it.
 *
 * @property string $id
 * @property string $stay_id
 * @property string $key
 * @property array{parts: array<string, string>, asks: list<array{words: string, day: ?string}>, contact: array{name: string, phone: string}} $body
 * @property ?array{at: string, by: string, old: bool, lines: list<array{state: string, name: string, how: string, for: string}>} $medicines
 * @property string $made_by
 * @property ?string $signed_by
 * @property ?Carbon $signed_at
 * @property ?Carbon $off_at
 * @property Carbon $created_at
 */
final class NextReport extends Model
{
    use BelongsToCentre, HasUuids;

    protected $table = 'next_reports';

    public const ?string UPDATED_AT = null;

    protected $fillable = ['stay_id', 'key', 'body', 'medicines', 'made_by', 'signed_by', 'signed_at', 'off_by', 'off_at'];

    protected $attributes = ['medicines' => null, 'signed_by' => null, 'signed_at' => null, 'off_by' => null, 'off_at' => null];

    protected function casts(): array
    {
        return ['body' => LockedByCentre::class, 'medicines' => LockedByCentre::class, 'signed_at' => 'datetime', 'off_at' => 'datetime', 'created_at' => 'datetime'];
    }
}
