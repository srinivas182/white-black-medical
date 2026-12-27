<?php

declare(strict_types=1);

namespace App\Employers;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $day_id
 * @property string $worker_id
 * @property string $at
 * @property string $state booked, came, missed or off
 * @property string $booked_by employer or centre
 * @property ?Carbon $marked_at
 * @property ?string $marked_by
 * @property ?string $invoice_id
 * @property EmployerDay $group
 * @property EmployerWorker $worker
 */
final class EmployerSeat extends Model
{
    use BelongsToCentre, HasUuids;

    protected $table = 'employer_seats';

    protected $fillable = ['day_id', 'worker_id', 'at', 'state', 'booked_by', 'marked_at', 'marked_by', 'invoice_id'];

    protected $attributes = ['state' => 'booked', 'marked_at' => null, 'marked_by' => null, 'invoice_id' => null];

    protected function casts(): array
    {
        return ['marked_at' => 'datetime'];
    }

    /** @return BelongsTo<EmployerDay, $this> */
    public function group(): BelongsTo
    {
        return $this->belongsTo(EmployerDay::class, 'day_id');
    }

    /** @return BelongsTo<EmployerWorker, $this> */
    public function worker(): BelongsTo
    {
        return $this->belongsTo(EmployerWorker::class);
    }
}
