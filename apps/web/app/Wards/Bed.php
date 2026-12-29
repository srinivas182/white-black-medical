<?php

declare(strict_types=1);

namespace App\Wards;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $ward_id
 * @property string $name
 * @property string $state open, cleaning, repair or closed
 * @property string $words
 * @property string $state_by
 * @property ?Carbon $state_at
 * @property bool $active
 * @property list<string> $marks Ids of BedMark
 * @property bool $clean_first
 * @property string $clean_words For the cleaner
 */
final class Bed extends Model
{
    use BelongsToCentre, HasUuids;

    protected $fillable = ['ward_id', 'name', 'state', 'words', 'state_by', 'state_at', 'active', 'marks', 'clean_first', 'clean_words'];

    protected $attributes = ['marks' => '[]', 'clean_first' => false, 'clean_words' => '', 'state' => 'open', 'words' => '', 'state_by' => '', 'state_at' => null, 'active' => true];

    protected function casts(): array
    {
        return ['active' => 'boolean', 'state_at' => 'datetime', 'marks' => 'array', 'clean_first' => 'boolean'];
    }
}
