<?php

declare(strict_types=1);

namespace App\Matching;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * What happened with a payment of a medical aid. Nobody can change it.
 *
 * @property int $id
 * @property string $remit_id
 * @property ?string $line_id
 * @property string $words
 * @property string $by_id
 * @property Carbon $created_at
 */
final class RemitNote extends Model
{
    use BelongsToCentre;

    public const null UPDATED_AT = null;

    protected $table = 'remit_notes';

    protected $fillable = ['remit_id', 'line_id', 'words', 'by_id'];

    protected $attributes = ['line_id' => null];

    protected function casts(): array
    {
        return ['words' => LockedByCentre::class];
    }
}
