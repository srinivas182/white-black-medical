<?php

declare(strict_types=1);

namespace App\Buying;

use App\Tenancy\BelongsToCentre;
use App\Tenancy\CentreContext;
use Illuminate\Database\Eloquent\Model;

/** @property int $manager_limit_cents A practice manager may buy up to this without the owner */
final class BuySettings extends Model
{
    use BelongsToCentre;

    public $incrementing = false;

    protected $primaryKey = 'centre_id';

    protected $keyType = 'string';

    protected $fillable = ['manager_limit_cents'];

    protected $attributes = ['manager_limit_cents' => 0];

    protected function casts(): array
    {
        return ['manager_limit_cents' => 'integer'];
    }

    public static function current(): self
    {
        return self::query()->find(app(CentreContext::class)->requireCentreId()) ?? new self;
    }
}
