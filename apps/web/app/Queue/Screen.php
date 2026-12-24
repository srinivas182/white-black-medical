<?php

declare(strict_types=1);

namespace App\Queue;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A television in a waiting room.
 *
 * @property string $id
 * @property ?string $for_centre_id
 * @property ?string $name
 * @property ?Carbon $code_ends_at
 * @property ?Carbon $seen_at
 */
final class Screen extends Model
{
    use HasUuids;

    protected $table = 'waiting_screens';

    protected $fillable = ['for_centre_id', 'name', 'word_mark', 'code_mark', 'code_ends_at', 'seen_at'];

    protected function casts(): array
    {
        return ['code_ends_at' => 'datetime', 'seen_at' => 'datetime'];
    }
}
