<?php

declare(strict_types=1);

namespace App\Talks;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Only added, never changed.
 *
 * @property string $id
 * @property string $centre_id
 * @property string $talk_id
 * @property ?string $staff_member_id
 * @property ?string $talk_guest_id
 * @property string $kind words, photo or advice
 * @property ?string $words
 * @property Carbon $created_at
 */
final class TalkLine extends Model
{
    use BelongsToCentre, HasUuids;

    public const null UPDATED_AT = null;

    protected $fillable = ['talk_id', 'staff_member_id', 'talk_guest_id', 'kind', 'words', 'key'];

    protected $attributes = ['staff_member_id' => null, 'talk_guest_id' => null, 'words' => null];

    protected function casts(): array
    {
        return ['words' => LockedByCentre::class];
    }

    public function path(): string
    {
        return "talks/{$this->centre_id}/{$this->talk_id}/{$this->id}";
    }
}
