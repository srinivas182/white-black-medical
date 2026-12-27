<?php

declare(strict_types=1);

namespace App\Employers;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $paper_id
 * @property string $way app, paper or here
 * @property ?string $link_id
 * @property ?string $made_by
 * @property ?Carbon $ended_at
 * @property ?string $ended_by patient or centre
 * @property Carbon $created_at
 */
final class FitYes extends Model
{
    use BelongsToCentre, HasUuids;

    protected $table = 'fit_yeses';

    protected $fillable = ['paper_id', 'way', 'link_id', 'made_by', 'ended_at', 'ended_by'];

    protected $attributes = ['link_id' => null, 'made_by' => null, 'ended_at' => null, 'ended_by' => null];

    protected function casts(): array
    {
        return ['ended_at' => 'datetime'];
    }
}
