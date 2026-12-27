<?php

declare(strict_types=1);

namespace App\Plain;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A sentence for patients that the doctors of this centre write often. It is their own: we deliver none.
 *
 * @property string $id
 * @property string $title
 * @property string $words
 * @property string $made_by
 * @property bool $gone
 */
final class PlainPhrase extends Model
{
    use BelongsToCentre, HasUuids;

    protected $fillable = ['title', 'words', 'made_by', 'gone'];

    protected $attributes = ['gone' => false];

    protected function casts(): array
    {
        return ['gone' => 'boolean'];
    }
}
