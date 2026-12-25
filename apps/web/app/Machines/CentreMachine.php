<?php

declare(strict_types=1);

namespace App\Machines;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A machine that stands in a centre. Only the centre reads this list.
 *
 * @property string $id
 * @property string $name
 * @property string $serial
 * @property string $serial_plain
 * @property string $place
 * @property bool $radiation
 * @property bool $keeps_data
 * @property ?string $vendor_id
 * @property string $helper
 * @property ?string $setup_job_id
 * @property ?string $loan_id
 * @property ?string $got_on
 * @property ?string $warranty_until
 * @property int $service_months
 * @property ?string $service_on
 * @property int $check_months
 * @property ?string $check_on
 * @property string $stage use, out, away or gone
 * @property ?string $out_why
 * @property ?string $out_words
 * @property ?Carbon $out_at
 * @property list<string> $told
 */
final class CentreMachine extends Model
{
    use BelongsToCentre, HasUuids;

    protected $fillable = ['name', 'serial', 'serial_plain', 'place', 'radiation', 'keeps_data', 'vendor_id', 'helper', 'setup_job_id', 'loan_id', 'got_on', 'warranty_until', 'service_months', 'service_on', 'check_months', 'check_on', 'stage', 'out_why', 'out_words', 'out_at', 'told'];

    protected $attributes = ['serial' => '', 'serial_plain' => '', 'place' => '', 'helper' => '', 'radiation' => false, 'keeps_data' => false, 'vendor_id' => null, 'setup_job_id' => null, 'loan_id' => null, 'got_on' => null, 'warranty_until' => null, 'service_months' => 12, 'service_on' => null, 'check_months' => 0, 'check_on' => null, 'stage' => 'use', 'out_why' => null, 'out_words' => null, 'out_at' => null, 'told' => '[]'];

    protected function casts(): array
    {
        return ['radiation' => 'boolean', 'keeps_data' => 'boolean', 'service_months' => 'integer', 'check_months' => 'integer', 'told' => 'array', 'out_at' => 'datetime'];
    }

    /** The next day on which somebody has to come. */
    public function nextOn(): ?string
    {
        $days = array_filter([$this->service_on, $this->check_on]);

        return $days === [] ? null : min($days);
    }
}
