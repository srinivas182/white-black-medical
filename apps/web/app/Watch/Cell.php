<?php

declare(strict_types=1);

namespace App\Watch;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Another cell: the same program, with its own centres, database and address. Both sides write the other one down, with one secret.
 *
 * @property string $name
 * @property string $title
 * @property string $address
 * @property string $secret
 * @property ?array{version: string, test: bool, country?: string, place?: string, ok: bool, alarms: int, used: int, room: int, setup?: ?bool, kit?: string, places?: bool, open?: bool, only?: ?string, print: string} $report
 * @property ?Carbon $said_at
 * @property ?Carbon $seen_at
 */
final class Cell extends Model
{
    protected $primaryKey = 'name';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $fillable = ['name', 'title', 'address', 'secret', 'report', 'said_at', 'seen_at'];

    protected $attributes = ['report' => null, 'said_at' => null, 'seen_at' => null];

    protected $hidden = ['secret'];

    protected function casts(): array
    {
        return ['secret' => 'encrypted', 'report' => 'array', 'said_at' => 'datetime', 'seen_at' => 'datetime'];
    }

    /** Full minutes since it spoke last. Null: it never did. */
    public function silentFor(): ?int
    {
        return $this->seen_at === null ? null : max(0, (int) $this->seen_at->diffInMinutes(now()));
    }
}
