<?php

declare(strict_types=1);

namespace App\LabTrial;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One test of one tube in both systems, as it stands now.
 *
 * @property string $id
 * @property string $trial_id
 * @property string $test_id
 * @property string $code
 * @property ?string $work_id
 * @property ?int $say_id
 * @property ?string $result_id
 * @property string $state ours, theirs, same, round, within, differs or off
 * @property bool $care
 * @property ?string $reason
 * @property bool $open
 * @property array<string, string> $offs
 * @property string $print
 * @property string $day
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
final class LabTrialRow extends Model
{
    use BelongsToCentre, HasUuids;

    protected $table = 'lab_trial_rows';

    protected $fillable = ['trial_id', 'test_id', 'code', 'work_id', 'say_id', 'result_id', 'state', 'care', 'reason', 'open', 'offs', 'print', 'day'];

    protected $attributes = ['care' => false, 'open' => false, 'offs' => '{}', 'reason' => null, 'say_id' => null, 'result_id' => null, 'work_id' => null];

    protected function casts(): array
    {
        return ['care' => 'boolean', 'open' => 'boolean', 'offs' => 'array', 'say_id' => 'integer'];
    }
}
