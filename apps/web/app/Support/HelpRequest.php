<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A question to HQ.
 *
 * @property string $id
 * @property int $number
 * @property string $kind centre, vendor or me
 * @property ?string $for_centre_id
 * @property ?string $vendor_id
 * @property string $account_id
 * @property string $name
 * @property string $phone
 * @property string $topic
 * @property ?string $page
 * @property string $stage open, answered or done
 * @property bool $urgent
 * @property ?Carbon $waiting_since
 * @property ?Carbon $first_answer_at
 * @property bool $unread
 * @property ?string $fix_id On the list of what HQ repairs
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
final class HelpRequest extends Model
{
    use HasUuids;

    protected $fillable = ['kind', 'for_centre_id', 'vendor_id', 'account_id', 'name', 'phone', 'topic', 'page', 'stage', 'urgent', 'waiting_since', 'first_answer_at', 'unread'];

    protected $attributes = ['stage' => 'open', 'urgent' => false, 'unread' => false, 'first_answer_at' => null, 'page' => null, 'for_centre_id' => null, 'vendor_id' => null];

    protected function casts(): array
    {
        return ['name' => 'encrypted', 'phone' => 'encrypted', 'urgent' => 'boolean', 'unread' => 'boolean', 'waiting_since' => 'datetime', 'first_answer_at' => 'datetime'];
    }

    /** @return HasMany<HelpMessage, $this> */
    public function messages(): HasMany
    {
        return $this->hasMany(HelpMessage::class, 'request_id')->orderBy('id');
    }
}
