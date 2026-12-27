<?php

declare(strict_types=1);

namespace App\Claims;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One question or one claim on its way to a medical aid. Its ID is the key at the service.
 *
 * @property string $id
 * @property string $kind ask or send
 * @property string $patient_id
 * @property ?string $claim_id
 * @property string $state waiting, done, refused, lost or stopped
 * @property string $why booked, morning or tap
 * @property int $tries
 * @property Carbon $next_at
 * @property ?string $note
 * @property ?array<string, mixed> $answer
 * @property ?string $asked_by
 * @property ?Carbon $done_at
 * @property ?string $batch_id Sent together with others
 * @property Carbon $created_at
 */
final class LinkJob extends Model
{
    use BelongsToCentre, HasUuids;

    protected $fillable = ['kind', 'patient_id', 'claim_id', 'state', 'why', 'tries', 'next_at', 'note', 'answer', 'asked_by', 'done_at', 'batch_id'];

    protected $attributes = ['state' => 'waiting', 'claim_id' => null, 'tries' => 0, 'note' => null, 'answer' => null, 'asked_by' => null, 'done_at' => null, 'batch_id' => null];

    protected function casts(): array
    {
        return ['answer' => LockedByCentre::class, 'tries' => 'integer', 'next_at' => 'datetime', 'done_at' => 'datetime'];
    }
}
