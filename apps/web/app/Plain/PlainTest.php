<?php

declare(strict_types=1);

namespace App\Plain;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * What a test looks at, in the words of the centre. We deliver none, and a patient sees it only after a doctor has read it.
 *
 * @property string $id
 * @property string $test_id
 * @property string $about
 * @property array<string, string> $parts
 * @property string $written_by
 * @property ?string $checked_by
 * @property ?Carbon $checked_at
 * @property ?string $text_key Ready words that a doctor of the centre chose
 * @property ?array<string, string> $part_keys The same for each value
 */
final class PlainTest extends Model
{
    use BelongsToCentre, HasUuids;

    protected $fillable = ['test_id', 'about', 'parts', 'written_by', 'checked_by', 'checked_at', 'text_key', 'part_keys'];

    protected function casts(): array
    {
        return ['parts' => 'array', 'part_keys' => 'array', 'checked_at' => 'datetime'];
    }
}
