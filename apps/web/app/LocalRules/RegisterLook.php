<?php

declare(strict_types=1);

namespace App\LocalRules;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Somebody has looked up a colleague in the register of the council. We never look there ourselves, and say so.
 *
 * @property int $id
 * @property string $staff_member_id
 * @property 'yes'|'limits'|'no'|'none' $result
 * @property array{number: string, how: string, words: ?string} $body
 * @property string $looked_on
 * @property ?string $until
 * @property bool $alone
 * @property string $made_by
 * @property Carbon $created_at
 */
final class RegisterLook extends Model
{
    use BelongsToCentre;

    public const ?string UPDATED_AT = null;

    protected $table = 'register_looks';

    protected $fillable = ['staff_member_id', 'result', 'body', 'looked_on', 'until', 'alone', 'made_by'];

    protected function casts(): array
    {
        return ['alone' => 'boolean', 'body' => LockedByCentre::class, 'created_at' => 'datetime'];
    }
}
