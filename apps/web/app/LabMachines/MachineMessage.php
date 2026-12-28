<?php

declare(strict_types=1);

namespace App\LabMachines;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One message of a machine, as it came. The database lets nobody change or delete it.
 *
 * @property string $id
 * @property string $machine_id
 * @property string $way
 * @property string $print
 * @property string $said Base64, because a machine does not always write clean text
 * @property int $size
 * @property bool $cut
 * @property Carbon $created_at
 */
final class MachineMessage extends Model
{
    use BelongsToCentre, HasUuids;

    public const ?string UPDATED_AT = null;

    protected $table = 'lab_messages';

    protected $fillable = ['machine_id', 'way', 'print', 'said', 'size', 'cut'];

    protected function casts(): array
    {
        return ['said' => LockedByCentre::class, 'size' => 'integer', 'cut' => 'boolean'];
    }

    public function text(): string
    {
        return (string) base64_decode($this->said, true);
    }
}
