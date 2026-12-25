<?php

declare(strict_types=1);

namespace App\Notes;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Not signed yet: nobody but the writer sees it, and it counts for nothing.
 *
 * @property string $id
 * @property string $patient_id
 * @property string $written_by
 * @property array<string, string> $body
 * @property Carbon $updated_at
 */
final class NoteDraft extends Model
{
    use BelongsToCentre, HasUuids;

    protected $fillable = ['patient_id', 'written_by', 'body'];

    protected function casts(): array
    {
        return ['body' => LockedByCentre::class];
    }
}
