<?php

declare(strict_types=1);

namespace App\Privacy;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One answer to one question. A new answer is a new line; the database refuses changes.
 *
 * @property int $id
 * @property string $person_id
 * @property string $purpose
 * @property bool $answer
 * @property string $text_version
 * @property bool $asked_person
 * @property bool $was_adult
 * @property string $channel
 * @property Carbon $created_at
 */
final class Consent extends Model
{
    public const null UPDATED_AT = null;

    protected $fillable = ['person_id', 'account_id', 'purpose', 'answer', 'text_version', 'asked_person', 'was_adult', 'channel'];

    protected function casts(): array
    {
        return ['answer' => 'boolean', 'asked_person' => 'boolean', 'was_adult' => 'boolean'];
    }
}
