<?php

declare(strict_types=1);

namespace App\Quality;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * What we learned, for the whole team. Without names.
 *
 * @property string $id
 * @property ?string $incident_id
 * @property string $title
 * @property string $words
 * @property string $made_by
 * @property ?Carbon $gone_at
 * @property Carbon $created_at
 */
final class Lesson extends Model
{
    use BelongsToCentre, HasUuids;

    protected $table = 'lessons';

    protected $fillable = ['incident_id', 'title', 'words', 'made_by', 'gone_at', 'key'];

    protected $attributes = ['incident_id' => null, 'gone_at' => null];

    protected function casts(): array
    {
        return ['title' => LockedByCentre::class, 'words' => LockedByCentre::class, 'gone_at' => 'datetime'];
    }
}
