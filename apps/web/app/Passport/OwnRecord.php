<?php

declare(strict_types=1);

namespace App\Passport;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A medicine or an allergy in the words of the patient. No centre reads it.
 *
 * @property string $id
 * @property string $person_id
 * @property string $kind medicine or allergy
 * @property array{name: string, how?: string, since?: string, from?: string, what?: string} $details
 * @property ?string $ended_on
 * @property Carbon $created_at
 */
final class OwnRecord extends Model
{
    use HasUuids;

    protected $fillable = ['person_id', 'kind', 'details', 'ended_on'];

    protected $attributes = ['ended_on' => null];

    protected function casts(): array
    {
        return ['details' => 'encrypted:array', 'ended_on' => 'string'];
    }
}
