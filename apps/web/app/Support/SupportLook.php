<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One person of HQ looks into chosen parts of a centre, for some hours, after a yes.
 *
 * @property string $id
 * @property string $for_centre_id
 * @property string $request_id
 * @property string $hq_member_id
 * @property string $hq_name
 * @property list<string> $areas
 * @property string $why
 * @property int $hours
 * @property string $state asked, open, refused or ended
 * @property ?string $answered_by
 * @property ?Carbon $ends_at
 * @property Carbon $created_at
 */
final class SupportLook extends Model
{
    use HasUuids;

    /** Patient files, visits, bills and income are not in this list, so nobody can ask for them. */
    public const array AREAS = ['setup' => 'Settings and connections', 'team' => 'Team and roles', 'prices' => 'Services and prices', 'diary' => 'Working hours and rooms', 'messages' => 'If messages were sent'];

    public const array HOURS = [1, 4, 24];

    protected $fillable = ['for_centre_id', 'request_id', 'hq_member_id', 'hq_name', 'areas', 'why', 'hours', 'state', 'answered_by', 'ends_at'];

    protected $attributes = ['state' => 'asked', 'answered_by' => null, 'ends_at' => null];

    protected function casts(): array
    {
        return ['areas' => 'array', 'hours' => 'integer', 'ends_at' => 'datetime'];
    }

    public function isOpen(): bool
    {
        return $this->state === 'open' && (bool) $this->ends_at?->isFuture();
    }
}
