<?php

declare(strict_types=1);

namespace App\SafetyReview;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One person from outside who looks at the program. No account: a link, and a code that came another way.
 *
 * @property string $id
 * @property int $number
 * @property 'care'|'security' $kind
 * @property string $name
 * @property string $company
 * @property string $work
 * @property string $scope
 * @property string $until
 * @property string $link_print
 * @property string $code_print
 * @property int $tries
 * @property ?Carbon $free_at
 * @property ?Carbon $stopped_at
 * @property ?Carbon $finished_at
 * @property ?string $verdict
 * @property string $made_by
 * @property string $made_name
 * @property Carbon $created_at
 */
final class SafetyReview extends Model
{
    use HasUuids;

    public const ?string UPDATED_AT = null;

    protected $fillable = ['kind', 'name', 'company', 'work', 'scope', 'until', 'link_print', 'code_print', 'tries', 'free_at', 'stopped_at', 'finished_at', 'verdict', 'made_by', 'made_name'];

    protected $attributes = ['tries' => 0, 'free_at' => null, 'stopped_at' => null, 'finished_at' => null, 'verdict' => null];

    protected function casts(): array
    {
        return ['number' => 'integer', 'until' => 'string', 'tries' => 'integer', 'free_at' => 'datetime', 'stopped_at' => 'datetime', 'finished_at' => 'datetime', 'created_at' => 'datetime'];
    }
}
