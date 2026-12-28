<?php

declare(strict_types=1);

namespace App\Matching;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Money that the centre does not ask for any more. One person asks, another one says yes.
 *
 * @property string $id
 * @property string $bill_id
 * @property int $cents
 * @property string $why
 * @property string $state asked, yes or no
 * @property string $asked_by
 * @property ?string $said_by
 * @property ?Carbon $said_at
 * @property bool $alone
 * @property ?string $note_id
 * @property Carbon $created_at
 */
final class LetGo extends Model
{
    use BelongsToCentre, HasUuids;

    protected $table = 'bill_let_gos';

    protected $fillable = ['bill_id', 'cents', 'why', 'state', 'asked_by', 'said_by', 'said_at', 'alone', 'note_id'];

    protected $attributes = ['state' => 'asked', 'said_by' => null, 'said_at' => null, 'alone' => false, 'note_id' => null];

    protected function casts(): array
    {
        return ['cents' => 'integer', 'why' => LockedByCentre::class, 'said_at' => 'datetime', 'alone' => 'boolean'];
    }
}
