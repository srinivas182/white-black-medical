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
 * @property ?string $email
 * @property ?string $partner_id Through whom it came
 * @property ?string $agent_id Who told them, when it was a person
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

    /** For a doctor who began alone. */
    public const array OWN_CHECKS = ['practice', 'council', 'person', 'agreement'];

    public const array OPEN = ['new', 'checking'];

    protected $fillable = ['centre_name', 'town', 'package', 'practice_number', 'council_number', 'trying_centre_id', 'partner_id', 'agent_id', 'contact_name', 'phone', 'phone_index', 'email', 'stage', 'checks', 'reason', 'handled_by', 'opened_centre_id', 'decided_at'];

    protected $attributes = ['email' => null, 'stage' => 'new', 'checks' => '[]', 'reason' => null, 'handled_by' => null, 'opened_centre_id' => null, 'decided_at' => null];

    protected function casts(): array
    {
        return ['council_number' => 'encrypted', 'contact_name' => 'encrypted', 'phone' => 'encrypted', 'email' => 'encrypted', 'reason' => 'encrypted', 'checks' => 'array', 'decided_at' => 'datetime'];
    }

    /** @return list<string> */
    public function needed(): array
    {
        return $this->trying_centre_id === null ? self::CHECKS : self::OWN_CHECKS;
    }

    public function isOpen(): bool
    {
        return in_array($this->stage, self::OPEN, true);
    }
}
