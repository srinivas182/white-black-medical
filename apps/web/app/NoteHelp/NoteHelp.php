<?php

declare(strict_types=1);

namespace App\NoteHelp;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One try of the computer to write a draft. Only for the person who asked. The words go away, the numbers stay.
 *
 * @phpstan-import-type Checked from DraftCheck
 *
 * @property string $id
 * @property string $centre_id
 * @property string $patient_id
 * @property string $asked_by
 * @property string $way
 * @property ?string $template
 * @property string $yes_by
 * @property string $state
 * @property string $service
 * @property int $seconds
 * @property ?string $words
 * @property ?Checked $draft
 * @property ?array<string, string> $taken
 * @property ?string $problem
 * @property ?int $took
 * @property int $lines
 * @property int $flagged
 * @property int $used_lines
 * @property ?int $changed
 * @property ?string $note_id
 * @property ?string $image_id For a report about this picture
 * @property Carbon $created_at
 */
final class NoteHelp extends Model
{
    use BelongsToCentre, HasUuids;

    protected $fillable = ['image_id', 'patient_id', 'asked_by', 'way', 'template', 'version', 'yes_by', 'state', 'service', 'seconds', 'words', 'draft', 'taken', 'problem', 'took', 'lines', 'flagged', 'used_lines', 'changed', 'note_id', 'key'];

    protected $attributes = ['image_id' => null, 'template' => null, 'seconds' => 0, 'words' => null, 'draft' => null, 'taken' => null, 'problem' => null, 'took' => null, 'lines' => 0, 'flagged' => 0, 'used_lines' => 0, 'changed' => null, 'note_id' => null];

    protected function casts(): array
    {
        return ['words' => LockedByCentre::class, 'draft' => LockedByCentre::class, 'taken' => LockedByCentre::class];
    }

    public function path(): string
    {
        return "sounds/{$this->centre_id}/{$this->id}";
    }
}
