<?php

declare(strict_types=1);

namespace App\Claims;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * What the medical aid said on one day. Nobody can change it.
 *
 * @property int $id
 * @property string $patient_id
 * @property string $day
 * @property string $way
 * @property string $active yes, no or unknown
 * @property string $left_over enough, part, none or unknown
 * @property ?int $cents
 * @property ?array{reference: string, words: string} $words
 * @property string $member The membership that was asked about
 * @property ?string $asked_by Null: the program asked by itself
 * @property Carbon $created_at
 */
final class BenefitCheck extends Model
{
    use BelongsToCentre;

    public const ?string UPDATED_AT = null;

    protected $fillable = ['patient_id', 'day', 'way', 'active', 'left_over', 'cents', 'words', 'member', 'asked_by', 'key'];

    protected function casts(): array
    {
        return ['words' => LockedByCentre::class, 'member' => LockedByCentre::class, 'cents' => 'integer'];
    }
}
