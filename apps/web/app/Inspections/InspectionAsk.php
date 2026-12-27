<?php

declare(strict_types=1);

namespace App\Inspections;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * An inspector asks for something that is not on the page.
 *
 * @property string $id
 * @property string $inspection_id
 * @property string $key
 * @property string $words
 * @property ?string $answer
 * @property ?string $answered_by
 * @property ?Carbon $answered_at
 * @property Carbon $created_at
 */
final class InspectionAsk extends Model
{
    use BelongsToCentre, HasUuids;

    protected $table = 'inspection_asks';

    protected $fillable = ['inspection_id', 'key', 'words', 'answer', 'answered_by', 'answered_at'];

    protected function casts(): array
    {
        return ['words' => LockedByCentre::class, 'answer' => LockedByCentre::class, 'answered_at' => 'datetime'];
    }
}
