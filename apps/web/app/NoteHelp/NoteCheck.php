<?php

declare(strict_types=1);

namespace App\NoteHelp;

use App\Centres\StaffMember;
use App\Notes\Note;
use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A note that a doctor has to sign too.
 *
 * @property string $id
 * @property string $note_id
 * @property string $asked_by
 * @property string $doctor_id
 * @property ?string $question
 * @property bool $urgent
 * @property ?bool $agreed
 * @property ?string $answer
 * @property ?string $answered_by
 * @property ?Carbon $answered_at
 * @property Carbon $created_at
 * @property Note $note
 * @property StaffMember $asker
 * @property StaffMember $doctor
 * @property ?StaffMember $answerer
 */
final class NoteCheck extends Model
{
    use BelongsToCentre, HasUuids;

    protected $fillable = ['note_id', 'asked_by', 'doctor_id', 'question', 'urgent', 'agreed', 'answer', 'answered_by', 'answered_at'];

    protected $attributes = ['question' => null, 'agreed' => null, 'answer' => null, 'answered_by' => null, 'answered_at' => null];

    protected function casts(): array
    {
        return ['question' => LockedByCentre::class, 'answer' => LockedByCentre::class, 'urgent' => 'boolean', 'agreed' => 'boolean', 'answered_at' => 'datetime'];
    }

    /** @return BelongsTo<Note, $this> */
    public function note(): BelongsTo
    {
        return $this->belongsTo(Note::class);
    }

    /** @return BelongsTo<StaffMember, $this> */
    public function asker(): BelongsTo
    {
        return $this->belongsTo(StaffMember::class, 'asked_by');
    }

    /** @return BelongsTo<StaffMember, $this> */
    public function doctor(): BelongsTo
    {
        return $this->belongsTo(StaffMember::class, 'doctor_id');
    }

    /** @return BelongsTo<StaffMember, $this> */
    public function answerer(): BelongsTo
    {
        return $this->belongsTo(StaffMember::class, 'answered_by');
    }
}
