<?php

declare(strict_types=1);

namespace App\WardLead;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A rule of the hospital: levels of care with the numbers for each shift, or one risk. Somebody else signs, and then it stays.
 *
 * @phpstan-type Level array{key: string, name: string, words: string, per: array<string, int>}
 * @phpstan-type Body array{levels?: list<Level>, roles?: list<string>, again: ?int, name?: string, todo?: list<string>}
 *
 * @property string $id
 * @property 'care'|'risk' $kind
 * @property string $root_id
 * @property Body $body
 * @property string $made_by
 * @property ?string $signed_by
 * @property ?Carbon $signed_at
 * @property ?Carbon $off_at
 * @property Carbon $created_at
 */
final class LeadRule extends Model
{
    use BelongsToCentre, HasUuids;

    public const ?string UPDATED_AT = null;

    protected $fillable = ['kind', 'root_id', 'body', 'made_by', 'signed_by', 'signed_at', 'off_by', 'off_at'];

    protected $attributes = ['signed_by' => null, 'signed_at' => null, 'off_by' => null, 'off_at' => null];

    protected function casts(): array
    {
        return ['body' => 'array', 'signed_at' => 'datetime', 'off_at' => 'datetime', 'created_at' => 'datetime'];
    }

    public static function care(): ?self
    {
        return self::query()->where('kind', 'care')->whereNotNull('signed_at')->whereNull('off_at')->first();
    }
}
