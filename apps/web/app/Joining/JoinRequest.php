<?php

declare(strict_types=1);

namespace App\Joining;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A centre that asks to join. HQ checks it before a centre exists.
 *
 * @property string $id
 * @property int $number
 * @property string $centre_name
 * @property string $town
 * @property string $package
 * @property ?string $practice_number
 * @property string $contact_name
 * @property string $phone
 * @property string $phone_index
 * @property string $stage new, checking, approved or refused
 * @property list<string> $checks
 * @property ?string $reason
 * @property ?string $handled_by
 * @property ?string $opened_centre_id
 * @property ?Carbon $decided_at
 * @property Carbon $created_at
 */
final class JoinRequest extends Model
{
    use HasUuids;

    /** What HQ checks before a yes. The key is stored, the words are on the screen. */
    public const array CHECKS = ['practice', 'person', 'agreement'];

    public const array OPEN = ['new', 'checking'];

    protected $fillable = ['centre_name', 'town', 'package', 'practice_number', 'contact_name', 'phone', 'phone_index', 'stage', 'checks', 'reason', 'handled_by', 'opened_centre_id', 'decided_at'];

    protected $attributes = ['stage' => 'new', 'checks' => '[]', 'reason' => null, 'handled_by' => null, 'opened_centre_id' => null, 'decided_at' => null];

    protected function casts(): array
    {
        return ['contact_name' => 'encrypted', 'phone' => 'encrypted', 'reason' => 'encrypted', 'checks' => 'array', 'decided_at' => 'datetime'];
    }

    public function isOpen(): bool
    {
        return in_array($this->stage, self::OPEN, true);
    }
}
