<?php

declare(strict_types=1);

namespace App\Notes;

use App\Centres\StaffMember;
use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A signed note. Never changed: a correction is a new version with a reason, and the old one stays readable.
 *
 * @property string $id
 * @property string $patient_id
 * @property ?string $visit_id
 * @property string $written_by
 * @property array<string, string> $body See packages/domain/note.json
 * @property bool $closed Only the writer reads it
 * @property string $about_day
 * @property ?string $late
 * @property ?string $corrects_id
 * @property ?string $why
 * @property bool $helped A computer wrote the first draft
 * @property Carbon $created_at
 * @property StaffMember $person
 */
final class Note extends Model
{
    use BelongsToCentre, HasUuids;

    public const null UPDATED_AT = null;

    protected $fillable = ['patient_id', 'visit_id', 'written_by', 'body', 'closed', 'about_day', 'late', 'corrects_id', 'why', 'key', 'helped'];

    protected $attributes = ['visit_id' => null, 'late' => null, 'corrects_id' => null, 'why' => null, 'helped' => false];

    protected function casts(): array
    {
        return ['body' => LockedByCentre::class, 'late' => LockedByCentre::class, 'why' => LockedByCentre::class, 'closed' => 'boolean', 'helped' => 'boolean'];
    }

    /** @return BelongsTo<StaffMember, $this> */
    public function person(): BelongsTo
    {
        return $this->belongsTo(StaffMember::class, 'written_by');
    }

    public function isReadableBy(StaffMember $me): bool
    {
        return ! $this->closed || $this->written_by === $me->id;
    }
}
