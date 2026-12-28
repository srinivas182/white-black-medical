<?php

declare(strict_types=1);

namespace App\ClaimStart;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * HQ let a centre begin with real claims, or stopped it. Each line stays.
 *
 * @property int $id
 * @property string $for_centre_id
 * @property bool $open
 * @property string $agreed
 * @property string $words
 * @property string $by
 * @property Carbon $created_at
 */
final class ClaimOpen extends Model
{
    public const null UPDATED_AT = null;

    protected $table = 'claim_opens';

    protected $fillable = ['for_centre_id', 'open', 'agreed', 'words', 'by'];

    protected function casts(): array
    {
        return ['open' => 'boolean'];
    }

    public static function now(string $centre): ?self
    {
        return self::query()->where('for_centre_id', $centre)->orderByDesc('id')->first();
    }
}
