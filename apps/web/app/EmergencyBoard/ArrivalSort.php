<?php

declare(strict_types=1);

namespace App\EmergencyBoard;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A person has given a colour. It is never changed: who looks again writes a new one, and the newest counts.
 *
 * @property int $id
 * @property string $arrival_id
 * @property string $key
 * @property string $form_id
 * @property string $line
 * @property string $words
 * @property ?Carbon $see_by
 * @property ?Carbon $again_by
 * @property string $made_by
 * @property Carbon $created_at
 */
final class ArrivalSort extends Model
{
    use BelongsToCentre;

    protected $table = 'arrival_sorts';

    public const ?string UPDATED_AT = null;

    protected $fillable = ['arrival_id', 'key', 'form_id', 'line', 'words', 'see_by', 'again_by', 'made_by'];

    protected function casts(): array
    {
        return ['words' => LockedByCentre::class, 'see_by' => 'datetime', 'again_by' => 'datetime', 'created_at' => 'datetime'];
    }
}
