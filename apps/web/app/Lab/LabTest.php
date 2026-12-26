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
 * @property bool $careful Has rules of its own, such as an HIV test
 * @property ?list<array{key: string, name: string, unit: string, kind: string, words: list<array{word: string, flag: string}>, ranges: list<array{sex: string, from: int, to: ?int, low: string, high: string, callLow: string, callHigh: string}>, least: string, most: string, jump?: string}> $parts
 * @property ?int $ready_minutes
 * @property ?string $machine_id
 * @property string $signer any or pathologist
 * @property bool $grouped Several usual ones may be signed together
 * @property string $copied_by
 * @property string $copied_on
 * @property LabPlace $lab
 */
final class LabTest extends Model
{
    use BelongsToCentre, HasUuids;

    protected $table = 'lab_tests';

    protected $fillable = ['lab_id', 'name', 'tube', 'keep', 'hours', 'prepare', 'alone', 'active', 'copied_by', 'copied_on', 'careful', 'parts', 'parts_by', 'parts_on', 'ready_minutes', 'machine_id', 'signer', 'grouped'];

    protected $attributes = ['active' => true, 'careful' => false, 'parts' => null, 'ready_minutes' => null, 'machine_id' => null, 'signer' => 'any', 'grouped' => false];

    protected function casts(): array
    {
        return ['hours' => 'integer', 'careful' => 'boolean', 'parts' => 'array', 'ready_minutes' => 'integer', 'alone' => 'boolean', 'active' => 'boolean', 'grouped' => 'boolean'];
    }

    /** @return BelongsTo<LabPlace, $this> */
    public function lab(): BelongsTo
    {
        return $this->belongsTo(LabPlace::class, 'lab_id');
    }
}
