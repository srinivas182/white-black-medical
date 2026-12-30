<?php

declare(strict_types=1);

namespace App\HourChart;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A sheet of the hospital. One person writes it, another one signs. A signed one is never changed.
 *
 * @phpstan-type HourSheet array{every: int, lines: list<array{key: string, title: string, kind: string, unit: string}>}
 * @phpstan-type LastSheet array{steps: list<array{key: string, words: string, who: string, paper: bool}>}
 *
 * @property string $id
 * @property 'hours'|'last' $kind
 * @property ?string $replaces_id
 * @property string $name
 * @property array<string, mixed> $body
 * @property string $made_by
 * @property ?string $signed_by
 * @property ?Carbon $signed_at
 * @property ?Carbon $off_at
 * @property Carbon $created_at
 */
final class CareSheet extends Model
{
    use BelongsToCentre, HasUuids;

    protected $table = 'care_sheets';

    public const ?string UPDATED_AT = null;

    protected $fillable = ['kind', 'replaces_id', 'name', 'body', 'made_by', 'signed_by', 'signed_at', 'off_by', 'off_at'];

    protected $attributes = ['replaces_id' => null, 'signed_by' => null, 'signed_at' => null, 'off_by' => null, 'off_at' => null];

    protected function casts(): array
    {
        return ['body' => 'array', 'signed_at' => 'datetime', 'off_at' => 'datetime', 'created_at' => 'datetime'];
    }

    /** @return HourSheet */
    public function hours(): array
    {
        /** @var HourSheet $body */
        $body = $this->body;

        return $body;
    }

    /** @return LastSheet */
    public function last(): array
    {
        /** @var LastSheet $body */
        $body = $this->body;

        return $body;
    }
}
