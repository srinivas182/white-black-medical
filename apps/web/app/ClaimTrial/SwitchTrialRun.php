<?php

declare(strict_types=1);

namespace App\ClaimTrial;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * All cases of the trial against one switch, at one time. The database lets nobody change it.
 *
 * @phpstan-type Step array{ask: string, sent: array<string, mixed>, came: array<string, mixed>|string|null, ms: int}
 * @phpstan-type Done array{key: string, good: bool, why: string, steps: list<Step>}
 *
 * @property string $id
 * @property string $service
 * @property string $version
 * @property int $cases
 * @property int $good
 * @property list<Done> $body
 * @property string $by
 * @property Carbon $created_at
 */
final class SwitchTrialRun extends Model
{
    use HasUuids;

    public const ?string UPDATED_AT = null;

    protected $table = 'switch_trials';

    protected $fillable = ['service', 'version', 'cases', 'good', 'body', 'by'];

    protected function casts(): array
    {
        return ['cases' => 'integer', 'good' => 'integer', 'body' => 'array'];
    }
}
