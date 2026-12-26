<?php

declare(strict_types=1);

namespace App\Finance;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Carbon;

/**
 * The share of one doctor in one month, exactly as the doctor saw it. A change makes a new version.
 *
 * @property string $id
 * @property string $staff_member_id
 * @property string $month
 * @property int $version
 * @property array<string, mixed> $body
 * @property string $state sent, agreed or asked
 * @property ?string $answer
 * @property ?Carbon $answered_at
 * @property ?string $paid_on
 * @property string $made_by
 * @property Carbon $created_at
 */
final class DoctorStatement extends Model
{
    use BelongsToCentre, HasUuids;

    protected $fillable = ['staff_member_id', 'month', 'version', 'body', 'state', 'answer', 'answered_at', 'paid_on', 'made_by'];

    protected $attributes = ['state' => 'sent', 'answer' => null, 'answered_at' => null, 'paid_on' => null];

    protected function casts(): array
    {
        return ['month' => 'string', 'version' => 'integer', 'body' => LockedByCentre::class, 'answer' => LockedByCentre::class, 'answered_at' => 'datetime', 'paid_on' => 'string'];
    }

    public function total(): int
    {
        return (int) $this->body['total'];
    }

    /** @return Builder<self> The newest version of each doctor and month */
    public static function newest(): Builder
    {
        return self::query()->whereNotExists(fn (QueryBuilder $q) => $q->from('doctor_statements as later')->whereColumn('later.staff_member_id', 'doctor_statements.staff_member_id')->whereColumn('later.month', 'doctor_statements.month')->whereColumn('later.version', '>', 'doctor_statements.version'));
    }
}
