<?php

declare(strict_types=1);

namespace App\Claims;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * The code of one service. Typed by the centre: we deliver no codes.
 *
 * @property string $service_id
 * @property string $code
 * @property bool $auth The medical aid has to say yes before
 * @property bool $referral Another doctor has to send the patient
 */
final class ClaimService extends Model
{
    use BelongsToCentre, HasUuids;

    protected $fillable = ['service_id', 'code', 'auth', 'referral'];

    protected function casts(): array
    {
        return ['auth' => 'boolean', 'referral' => 'boolean'];
    }
}
