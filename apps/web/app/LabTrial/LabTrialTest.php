<?php

declare(strict_types=1);

namespace App\LabTrial;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One test of a trial. The newest trial of a test decides.
 *
 * @property string $id
 * @property string $trial_id
 * @property string $test_id
 * @property bool $open Taken out before anything was compared
 * @property Carbon $created_at
 */
final class LabTrialTest extends Model
{
    use BelongsToCentre, HasUuids;

    protected $table = 'lab_trial_tests';

    protected $fillable = ['trial_id', 'test_id', 'open'];

    protected $attributes = ['open' => false];

    protected function casts(): array
    {
        return ['open' => 'boolean'];
    }
}
