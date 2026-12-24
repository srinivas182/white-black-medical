<?php

declare(strict_types=1);

namespace App\Passport;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A photo of a paper. The picture itself lies locked on the private disk, under the ID.
 *
 * @property string $id
 * @property string $person_id
 * @property string $kind
 * @property string $title
 * @property string $day
 * @property int $bytes
 * @property Carbon $created_at
 */
final class Paper extends Model
{
    use HasUuids;

    public const null UPDATED_AT = null;

    public const array KINDS = ['result', 'letter', 'prescription', 'card', 'other'];

    protected $fillable = ['person_id', 'kind', 'title', 'day', 'bytes'];

    protected function casts(): array
    {
        return ['title' => 'encrypted', 'day' => 'string', 'bytes' => 'integer'];
    }

    public function path(): string
    {
        return "papers/{$this->id}";
    }
}
