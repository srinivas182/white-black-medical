<?php

declare(strict_types=1);

namespace App\GoingHome;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One thing that was said about a page, by the patient or by the hospital. Never changed: the newest counts.
 *
 * @property int $id
 * @property string $paper_id
 * @property string $key
 * @property string $kind said, heard, read, given, ask or reply
 * @property array<string, mixed> $body
 * @property string $by
 * @property ?string $staff_id
 * @property Carbon $created_at
 */
final class HomeTold extends Model
{
    use BelongsToCentre;

    protected $table = 'home_lines';

    public const ?string UPDATED_AT = null;

    protected $fillable = ['paper_id', 'key', 'kind', 'body', 'by', 'staff_id'];

    protected $attributes = ['staff_id' => null];

    protected function casts(): array
    {
        return ['body' => LockedByCentre::class, 'by' => LockedByCentre::class, 'created_at' => 'datetime'];
    }
}
