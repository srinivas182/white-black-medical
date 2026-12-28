<?php

declare(strict_types=1);

namespace App\ClaimTrial;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One medical aid that HQ has opened on one switch.
 *
 * @property string $id
 * @property string $service
 * @property string $scheme
 * @property string $plain
 * @property string $by
 * @property ?Carbon $stopped_at
 * @property ?string $stopped_by
 * @property ?string $why
 * @property Carbon $created_at
 */
final class SwitchAid extends Model
{
    use HasUuids;

    protected $fillable = ['service', 'scheme', 'plain', 'by', 'stopped_at', 'stopped_by', 'why'];

    protected function casts(): array
    {
        return ['stopped_at' => 'datetime'];
    }
}
