<?php

declare(strict_types=1);

namespace App\Tenancy;

use Illuminate\Database\Eloquent\Model;

/** Fills in the current centre. The database still checks it on every write. */
trait BelongsToCentre
{
    protected static function bootBelongsToCentre(): void
    {
        static::creating(function (Model $model): void {
            $model->setAttribute('centre_id', app(CentreContext::class)->requireCentreId());
        });
    }
}
