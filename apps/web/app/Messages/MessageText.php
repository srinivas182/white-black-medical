<?php

declare(strict_types=1);

namespace App\Messages;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * An own text of a centre, with the blanks still open.
 *
 * @property string $template
 * @property string $text
 * @property Carbon $updated_at
 */
final class MessageText extends Model
{
    use BelongsToCentre, HasUuids;

    protected $fillable = ['template', 'text'];
}
