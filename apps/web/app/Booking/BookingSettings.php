<?php

declare(strict_types=1);

namespace App\Booking;

use App\Tenancy\BelongsToCentre;
use App\Tenancy\CentreContext;
use Illuminate\Database\Eloquent\Model;

/**
 * What patients of this centre may book themselves. One line per centre.
 *
 * @property bool $open
 * @property string $phone
 * @property int $lead_hours
 * @property int $days_ahead
 * @property int $change_hours
 * @property list<string> $people
 */
final class BookingSettings extends Model
{
    use BelongsToCentre;

    public $incrementing = false;

    protected $table = 'online_booking';

    protected $primaryKey = 'centre_id';

    protected $keyType = 'string';

    protected $fillable = ['open', 'phone', 'lead_hours', 'days_ahead', 'change_hours', 'people'];

    protected $attributes = ['open' => false, 'phone' => '', 'lead_hours' => 2, 'days_ahead' => 30, 'change_hours' => 24, 'people' => '[]'];

    protected function casts(): array
    {
        return ['open' => 'boolean', 'lead_hours' => 'integer', 'days_ahead' => 'integer', 'change_hours' => 'integer', 'people' => 'array'];
    }

    public static function current(): self
    {
        return self::query()->find(app(CentreContext::class)->requireCentreId()) ?? new self;
    }
}
