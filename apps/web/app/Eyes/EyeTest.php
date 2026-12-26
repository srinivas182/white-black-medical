<?php

declare(strict_types=1);

namespace App\Eyes;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One eye test. Never changed: a correction is a new one with a reason.
 *
 * @phpstan-type Eye array{plain: string, sphere: string, cylinder: string, axis: string, add: string, best: string, half: string, height: string}
 *
 * @property string $id
 * @property string $patient_id
 * @property string $tested_on
 * @property array{reason: string, right: Eye, left: Eye, words: string} $body
 * @property ?string $corrects_id
 * @property ?string $why
 * @property string $made_by
 * @property Carbon $created_at
 */
final class EyeTest extends Model
{
    use BelongsToCentre, HasUuids;

    public const null UPDATED_AT = null;

    protected $fillable = ['patient_id', 'tested_on', 'body', 'corrects_id', 'why', 'made_by', 'key'];

    protected $attributes = ['corrects_id' => null, 'why' => null];

    protected function casts(): array
    {
        return ['body' => LockedByCentre::class, 'why' => LockedByCentre::class];
    }
}
