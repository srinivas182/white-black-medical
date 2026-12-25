<?php

declare(strict_types=1);

namespace App\VisitPackages;

use App\Prices\Service;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What a centre sells ahead: a number of visits of one service, at the normal price.
 *
 * @property string $id
 * @property string $name
 * @property string $service_id
 * @property int $visits
 * @property bool $open
 * @property Service $service
 */
final class PackageOffer extends Model
{
    use BelongsToCentre, HasUuids;

    protected $fillable = ['name', 'service_id', 'visits', 'open'];

    protected $attributes = ['open' => true];

    protected function casts(): array
    {
        return ['visits' => 'integer', 'open' => 'boolean'];
    }

    /** @return BelongsTo<Service, $this> */
    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }
}
