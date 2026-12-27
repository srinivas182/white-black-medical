<?php

declare(strict_types=1);

namespace App\Imaging;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One signed version of a report. A mistake becomes a new version, the old one stays.
 *
 * @property string $id
 * @property string $order_id
 * @property int $version
 * @property array{seen: string, conclusion: string, limits: string, compared: list<array{id: string, words: string}>} $body
 * @property bool $urgent
 * @property string $read_on
 * @property bool $drafted
 * @property ?string $why
 * @property string $signed_by
 * @property string $title
 * @property string $registration
 * @property Carbon $created_at
 */
final class PictureReport extends Model
{
    use BelongsToCentre, HasUuids;

    public const ?string UPDATED_AT = null;

    protected $table = 'image_reports';

    protected $fillable = ['order_id', 'version', 'body', 'urgent', 'read_on', 'drafted', 'why', 'signed_by', 'title', 'registration'];

    protected function casts(): array
    {
        return ['body' => LockedByCentre::class, 'why' => LockedByCentre::class, 'urgent' => 'boolean', 'drafted' => 'boolean', 'version' => 'integer'];
    }
}
