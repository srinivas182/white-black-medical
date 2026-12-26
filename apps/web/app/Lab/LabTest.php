<?php

declare(strict_types=1);

namespace App\Lab;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One test as the handbook of the laboratory has it. A person of the centre copied it from there.
 *
 * @property string $id
 * @property string $lab_id
 * @property string $name
 * @property string $tube
 * @property string $keep
 * @property ?int $hours
 * @property string $prepare
 * @property bool $alone
 * @property bool $active
 * @property string $copied_by
 * @property string $copied_on
 * @property LabPlace $lab
 */
final class LabTest extends Model
{
    use BelongsToCentre, HasUuids;

    protected $table = 'lab_tests';

    protected $fillable = ['lab_id', 'name', 'tube', 'keep', 'hours', 'prepare', 'alone', 'active', 'copied_by', 'copied_on'];

    protected $attributes = ['active' => true];

    protected function casts(): array
    {
        return ['hours' => 'integer', 'alone' => 'boolean', 'active' => 'boolean'];
    }

    /** @return BelongsTo<LabPlace, $this> */
    public function lab(): BelongsTo
    {
        return $this->belongsTo(LabPlace::class, 'lab_id');
    }
}
