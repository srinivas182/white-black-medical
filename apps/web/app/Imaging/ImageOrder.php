<?php

declare(strict_types=1);

namespace App\Imaging;

use App\Patients\Patient;
use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One picture that somebody asked for, from the question to the dose.
 *
 * @property string $id
 * @property int $number
 * @property string $patient_id
 * @property string $exam_id
 * @property array{exam: string, reason: string, from: string, fromNumber: string} $about
 * @property string $kind
 * @property string $side
 * @property int $minutes
 * @property bool $urgent
 * @property string $state
 * @property ?string $machine_id
 * @property ?Carbon $starts_at
 * @property ?Carbon $ends_at
 * @property string $ordered_by
 * @property ?string $checked_by
 * @property ?Carbon $checked_at
 * @property ?array<string, mixed> $answers
 * @property ?array{go: bool, words: string, by: string, phone: bool, at: string} $decision
 * @property ?string $done_by
 * @property ?Carbon $done_at
 * @property ?int $exposures
 * @property ?int $repeats
 * @property ?string $repeat_why
 * @property ?array<string, float> $dose
 * @property ?array{held: string, holder: string, note: string} $done_words
 * @property ?string $problem
 * @property string $key
 * @property Carbon $created_at
 * @property-read Patient $patient
 * @property-read ImageExam $exam
 * @property-read ?ImageMachine $machine
 */
final class ImageOrder extends Model
{
    use BelongsToCentre, HasUuids;

    protected $fillable = ['number', 'patient_id', 'exam_id', 'about', 'kind', 'side', 'minutes', 'urgent', 'state', 'machine_id', 'starts_at', 'ends_at', 'ordered_by', 'checked_by', 'checked_at', 'answers', 'decision', 'done_by', 'done_at', 'exposures', 'repeats', 'repeat_why', 'dose', 'done_words', 'problem', 'key'];

    protected $attributes = ['state' => 'wait', 'side' => '', 'urgent' => false, 'machine_id' => null, 'starts_at' => null, 'checked_by' => null, 'checked_at' => null, 'answers' => null, 'decision' => null, 'done_by' => null, 'done_at' => null, 'exposures' => null, 'repeats' => null, 'repeat_why' => null, 'dose' => null, 'done_words' => null, 'problem' => null];

    protected function casts(): array
    {
        return [
            'about' => LockedByCentre::class, 'answers' => LockedByCentre::class, 'decision' => LockedByCentre::class, 'done_words' => LockedByCentre::class, 'problem' => LockedByCentre::class, 'dose' => 'array', 'urgent' => 'boolean', 'minutes' => 'integer', 'exposures' => 'integer', 'repeats' => 'integer',
            'starts_at' => 'datetime', 'ends_at' => 'datetime', 'checked_at' => 'datetime', 'done_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Patient, $this> Also a file that was put together with another one */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class)->withoutGlobalScope('real');
    }

    /** @return BelongsTo<ImageExam, $this> */
    public function exam(): BelongsTo
    {
        return $this->belongsTo(ImageExam::class);
    }

    /** @return BelongsTo<ImageMachine, $this> */
    public function machine(): BelongsTo
    {
        return $this->belongsTo(ImageMachine::class);
    }
}
