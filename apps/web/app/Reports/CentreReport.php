<?php

declare(strict_types=1);

namespace App\Reports;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A saved question. Never an answer: whoever opens it is asked again what he may see.
 *
 * @property string $id
 * @property string $name
 * @property array{measure: string, split: string, period: string, filters: array<string, string>} $question
 * @property string $made_by
 * @property list<string> $roles
 * @property string $every never, week or month
 * @property ?string $told_on
 */
final class CentreReport extends Model
{
    use BelongsToCentre, HasUuids;

    protected $fillable = ['name', 'question', 'made_by', 'roles', 'every', 'told_on'];

    protected $attributes = ['roles' => '[]', 'every' => 'never', 'told_on' => null];

    protected function casts(): array
    {
        return ['name' => LockedByCentre::class, 'question' => 'array', 'roles' => 'array'];
    }
}
