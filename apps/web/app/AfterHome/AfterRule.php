<?php

declare(strict_types=1);

namespace App\AfterHome;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * When the hospital asks how somebody is, what it asks, and how often it calls. A doctor who did not write it signs.
 *
 * @property string $id
 * @property array{days: int, tries: int, readDays: int, questions: list<array{key: string, words: string, look: string}>} $body
 * @property string $made_by
 * @property ?string $signed_by
 * @property ?Carbon $signed_at
 * @property ?Carbon $off_at
 * @property Carbon $created_at
 */
final class AfterRule extends Model
{
    use BelongsToCentre, HasUuids;

    protected $table = 'after_rules';

    public const ?string UPDATED_AT = null;

    protected $fillable = ['body', 'made_by', 'signed_by', 'signed_at', 'off_by', 'off_at'];

    protected $attributes = ['signed_by' => null, 'signed_at' => null, 'off_by' => null, 'off_at' => null];

    protected function casts(): array
    {
        return ['body' => 'array', 'signed_at' => 'datetime', 'off_at' => 'datetime', 'created_at' => 'datetime'];
    }

    public static function now(): ?self
    {
        return self::query()->whereNotNull('signed_at')->whereNull('off_at')->first();
    }
}
