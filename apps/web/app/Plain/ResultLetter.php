<?php

declare(strict_types=1);

namespace App\Plain;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One time that a doctor let a patient see a result. The words of the doctor stand with the result itself (LabWork::advice).
 *
 * @property string $id
 * @property string $work_id
 * @property string $result_id
 * @property string $head
 * @property string $next
 * @property ?string $next_on
 * @property string $lang
 * @property ?int $voice_bytes
 * @property ?string $voice_kind
 * @property ?int $voice_seconds
 * @property string $shown_by
 * @property ?Carbon $opened_at
 * @property ?Carbon $clear_at
 * @property ?Carbon $asked_at
 * @property ?Carbon $answered_at
 * @property ?Carbon $called_at
 * @property ?Carbon $gone_at
 * @property Carbon $created_at
 */
final class ResultLetter extends Model
{
    use BelongsToCentre, HasUuids;

    protected $fillable = ['work_id', 'result_id', 'head', 'next', 'next_on', 'lang', 'voice_bytes', 'voice_kind', 'voice_seconds', 'shown_by', 'opened_at', 'clear_at', 'asked_at', 'answered_at', 'called_at', 'gone_at'];

    protected function casts(): array
    {
        return ['voice_bytes' => 'integer', 'voice_seconds' => 'integer', 'opened_at' => 'datetime', 'clear_at' => 'datetime', 'asked_at' => 'datetime', 'answered_at' => 'datetime', 'called_at' => 'datetime', 'gone_at' => 'datetime'];
    }

    public function voicePath(): string
    {
        return "voices/{$this->getAttribute('centre_id')}/{$this->id}";
    }
}
