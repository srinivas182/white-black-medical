<?php

declare(strict_types=1);

namespace App\Lab;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A signature under one version of a result, or words added later. The database lets nobody change or delete it.
 *
 * @property string $id
 * @property string $work_id
 * @property string $result_id
 * @property string $kind sign or more
 * @property ?string $group_id
 * @property ?string $words
 * @property string $signed_by
 * @property string $name
 * @property ?string $paper
 * @property bool $pathologist
 * @property Carbon $created_at
 */
final class LabSign extends Model
{
    use BelongsToCentre, HasUuids;

    public const ?string UPDATED_AT = null;

    protected $fillable = ['work_id', 'result_id', 'kind', 'group_id', 'words', 'signed_by', 'name', 'paper', 'pathologist'];

    protected function casts(): array
    {
        return ['words' => LockedByCentre::class, 'name' => LockedByCentre::class, 'paper' => LockedByCentre::class, 'pathologist' => 'boolean'];
    }
}
