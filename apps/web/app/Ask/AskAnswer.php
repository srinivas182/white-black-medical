<?php

declare(strict_types=1);

namespace App\Ask;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * An answer that HQ has written, beside the ones of the program. It counts when a second person has agreed.
 *
 * @property string $id
 * @property string $side
 * @property string $question
 * @property string $answer
 * @property string $words
 * @property string $web
 * @property string $state
 * @property string $made_id
 * @property string $made_by
 * @property ?string $agreed_by
 * @property Carbon $created_at
 */
final class AskAnswer extends Model
{
    use HasUuids;

    public const ?string UPDATED_AT = null;

    protected $fillable = ['side', 'question', 'answer', 'words', 'web', 'state', 'made_id', 'made_by', 'agreed_by'];

    protected $attributes = ['agreed_by' => null];
}
