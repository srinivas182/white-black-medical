<?php

declare(strict_types=1);

namespace App\Imaging;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * What a patient reads about a picture, in the words of the doctor. It belongs to one version of the report.
 *
 * @property string $id
 * @property string $order_id
 * @property string $report_id
 * @property string $head
 * @property string $words
 * @property string $next
 * @property ?string $next_on
 * @property string $lang
 * @property bool $whole
 * @property string $shown_by
 * @property ?Carbon $opened_at
 * @property ?Carbon $gone_at
 * @property Carbon $created_at
 */
final class PictureLetter extends Model
{
    use BelongsToCentre, HasUuids;

    protected $table = 'image_letters';

    protected $fillable = ['order_id', 'report_id', 'head', 'words', 'next', 'next_on', 'lang', 'whole', 'shown_by', 'opened_at', 'gone_at'];

    protected function casts(): array
    {
        return ['words' => LockedByCentre::class, 'whole' => 'boolean', 'opened_at' => 'datetime', 'gone_at' => 'datetime'];
    }
}
