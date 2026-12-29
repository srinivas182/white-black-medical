<?php

declare(strict_types=1);

namespace App\Wards;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * What the patient said about one person. The newest line counts, and no line can be changed.
 *
 * @property int $id
 * @property string $relative_id
 * @property bool $yes
 * @property list<string> $topics
 * @property string $way app, paper or hospital
 * @property ?string $words
 * @property ?string $made_by
 * @property Carbon $created_at
 */
final class FamilyYes extends Model
{
    use BelongsToCentre;

    public const ?string UPDATED_AT = null;

    protected $fillable = ['relative_id', 'yes', 'topics', 'way', 'words', 'made_by'];

    protected $table = 'family_yeses';

    protected function casts(): array
    {
        return ['yes' => 'boolean', 'topics' => 'array', 'words' => LockedByCentre::class];
    }
}
