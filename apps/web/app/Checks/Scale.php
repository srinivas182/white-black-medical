<?php

declare(strict_types=1);

namespace App\Checks;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Model;

/**
 * The words of this centre for how likely and how bad.
 *
 * @property list<string> $likely
 * @property list<string> $bad
 */
final class Scale extends Model
{
    use BelongsToCentre;

    protected $table = 'quality_scales';

    protected $fillable = ['likely', 'bad'];

    protected function casts(): array
    {
        return ['likely' => 'array', 'bad' => 'array'];
    }
}
