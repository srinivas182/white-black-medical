<?php

declare(strict_types=1);

namespace App\Matching;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One payment of a medical aid, with the claims that it pays.
 *
 * @property string $id
 * @property string $scheme
 * @property string $reference
 * @property string $paid_on
 * @property int $cents
 * @property int $many
 * @property ?string $line_id
 * @property bool $tied_itself
 * @property string $made_by
 * @property Carbon $created_at
 */
final class Remit extends Model
{
    use BelongsToCentre, HasUuids;

    protected $table = 'remits';

    protected $fillable = ['scheme', 'reference', 'paid_on', 'cents', 'many', 'line_id', 'tied_itself', 'made_by'];

    protected $attributes = ['line_id' => null, 'tied_itself' => false];

    protected function casts(): array
    {
        return ['cents' => 'integer', 'many' => 'integer', 'tied_itself' => 'boolean'];
    }
}
