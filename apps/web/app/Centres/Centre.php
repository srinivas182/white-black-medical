<?php

declare(strict_types=1);

namespace App\Centres;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $name
 * @property string $cell
 * @property string $country
 * @property string $package
 * @property string $status
 * @property string $news_pace first, normal or last
 * @property ?string $practice_of A practice centre of this one. Its status is never active
 * @property string $locked_key
 * @property ?Carbon $counted_since The owner agreed that HQ counts this centre in groups
 * @property ?Carbon $hospital_counted_since The owner agreed that HQ counts beds and waits together with other hospitals
 * @property ?string $counted_by
 * @property ?Carbon $first_opened_at
 * @property Carbon $created_at
 */
final class Centre extends Model
{
    use HasUuids;

    protected $fillable = ['name', 'cell', 'country', 'package', 'status', 'news_pace', 'locked_key', 'first_opened_at', 'practice_of'];

    protected $attributes = ['first_opened_at' => null, 'practice_of' => null, 'news_pace' => 'normal'];

    protected $hidden = ['locked_key'];

    protected function casts(): array
    {
        return ['first_opened_at' => 'datetime', 'counted_since' => 'datetime', 'hospital_counted_since' => 'datetime'];
    }
}
