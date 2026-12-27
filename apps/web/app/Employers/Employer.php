<?php

declare(strict_types=1);

namespace App\Employers;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $name
 * @property string $contact
 * @property ?string $address
 * @property ?string $vat_number
 * @property string $agreed_on
 * @property string $until
 * @property int $pay_days
 * @property list<array{key: string, name: string, cents: int, vat_kind: string}> $checks
 * @property string $state on or stopped
 * @property string $made_by
 * @property ?Carbon $stopped_at
 * @property ?string $stopped_why
 */
final class Employer extends Model
{
    use BelongsToCentre, HasUuids;

    protected $table = 'employers';

    protected $fillable = ['name', 'contact', 'address', 'vat_number', 'agreed_on', 'until', 'pay_days', 'checks', 'state', 'made_by', 'stopped_at', 'stopped_why'];

    protected $attributes = ['state' => 'on', 'address' => null, 'vat_number' => null, 'stopped_at' => null, 'stopped_why' => null];

    protected function casts(): array
    {
        return ['checks' => 'array', 'pay_days' => 'integer', 'stopped_at' => 'datetime'];
    }

    /** on, ended or stopped, on this day. */
    public function now(string $today): string
    {
        return $this->state === 'on' && $this->until < $today ? 'ended' : $this->state;
    }
}
