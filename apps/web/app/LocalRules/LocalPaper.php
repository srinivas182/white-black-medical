<?php

declare(strict_types=1);

namespace App\LocalRules;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One filled and signed paper. It is never changed: it can be taken back with a reason, and a new one is written.
 *
 * @property string $id
 * @property int $number
 * @property string $form_id
 * @property string $patient_id
 * @property array{title: string, source: string, fields: list<array{label: string, kind: string, value: string}>, patient: array{name: string, born: string, id: ?string, file: int}, signer: string, work: string, register: ?string, centre: string, address: string} $body
 * @property string $made_by
 * @property Carbon $created_at
 * @property ?Carbon $back_at
 * @property ?string $back_by
 * @property ?string $back_why
 */
final class LocalPaper extends Model
{
    use BelongsToCentre;
    use HasUuids;

    public const ?string UPDATED_AT = null;

    protected $table = 'local_papers';

    protected $fillable = ['id', 'number', 'form_id', 'patient_id', 'body', 'made_by', 'back_at', 'back_by', 'back_why'];

    protected function casts(): array
    {
        return ['body' => LockedByCentre::class, 'back_why' => LockedByCentre::class, 'created_at' => 'datetime', 'back_at' => 'datetime'];
    }
}
