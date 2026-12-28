<?php

declare(strict_types=1);

namespace App\Wards;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $title
 * @property string $body
 * @property string $no
 * @property bool $active
 * @property Carbon $created_at
 */
final class StayPaper extends Model
{
    use BelongsToCentre, HasUuids;

    protected $fillable = ['title', 'body', 'no', 'replaces_id', 'active', 'place', 'made_by'];

    protected $attributes = ['replaces_id' => null, 'active' => true, 'place' => 0];

    protected function casts(): array
    {
        return ['active' => 'boolean', 'place' => 'integer'];
    }
}
