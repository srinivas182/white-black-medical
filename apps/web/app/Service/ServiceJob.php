<?php

declare(strict_types=1);

namespace App\Service;

use App\Delivery\CrewMember;
use App\Shop\Branch;
use App\Shop\Vendor;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Work of a vendor on a machine of a centre. When it is done and safe, this is the signed report.
 *
 * @property string $id
 * @property int $number
 * @property string $for_centre_id
 * @property string $centre_name
 * @property string $vendor_id
 * @property ?string $branch_id
 * @property string $machine_id
 * @property string $asked_by
 * @property ?string $answered_by
 * @property string $kind repair, service or check
 * @property string $product
 * @property ?string $sent_serial
 * @property bool $radiation
 * @property bool $keeps_data
 * @property ?string $warranty_until
 * @property string $asked_words
 * @property array{address: string, person: string, phone: string, note: string} $door
 * @property string $stage
 * @property Carbon $answer_by
 * @property ?int $price_cents
 * @property ?int $vat_cents
 * @property ?string $price_words
 * @property ?string $price_until
 * @property ?string $reason
 * @property ?string $technician_id
 * @property ?string $day
 * @property ?string $code
 * @property int $code_tries
 * @property ?string $serial
 * @property array<string, string> $checks
 * @property ?string $reading
 * @property ?string $words
 * @property ?string $next_on
 * @property ?bool $erased
 * @property ?Carbon $away_at
 * @property ?string $worker
 * @property ?string $signer
 * @property ?string $proof
 * @property ?string $problem
 * @property bool $photo
 * @property ?Carbon $ended_at
 * @property ?Carbon $signed_at
 * @property list<string> $told
 * @property Carbon $created_at
 * @property-read Vendor $vendor
 * @property-read ?Branch $branch
 * @property-read ?CrewMember $technician
 */
final class ServiceJob extends Model
{
    use HasUuids;

    public const array ENDED = ['done', 'refused', 'cancelled'];

    protected $fillable = ['for_centre_id', 'centre_name', 'vendor_id', 'branch_id', 'machine_id', 'asked_by', 'answered_by', 'kind', 'product', 'sent_serial', 'radiation', 'keeps_data', 'warranty_until', 'asked_words', 'door', 'stage', 'answer_by', 'price_cents', 'vat_cents', 'price_words', 'price_until', 'reason', 'technician_id', 'day', 'code', 'code_tries', 'serial', 'checks', 'reading', 'words', 'next_on', 'erased', 'away_at', 'worker', 'signer', 'proof', 'problem', 'photo', 'ended_at', 'signed_at', 'told'];

    protected $attributes = ['stage' => 'asked', 'checks' => '{}', 'code_tries' => 0, 'photo' => false, 'told' => '[]', 'branch_id' => null, 'answered_by' => null];

    protected $hidden = ['code', 'signer', 'worker', 'asked_by', 'answered_by'];

    protected function casts(): array
    {
        return ['number' => 'integer', 'radiation' => 'boolean', 'keeps_data' => 'boolean', 'photo' => 'boolean', 'erased' => 'boolean', 'door' => 'encrypted:array', 'checks' => 'array', 'told' => 'array', 'price_cents' => 'integer', 'vat_cents' => 'integer', 'code_tries' => 'integer', 'worker' => 'encrypted', 'signer' => 'encrypted', 'code' => 'encrypted', 'answer_by' => 'datetime', 'away_at' => 'datetime', 'ended_at' => 'datetime', 'signed_at' => 'datetime'];
    }

    /** @return Builder<self> */
    public static function ofCentre(string $centreId): Builder
    {
        return self::query()->where('for_centre_id', $centreId);
    }

    /** @return BelongsTo<Vendor, $this> */
    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** @return BelongsTo<CrewMember, $this> */
    public function technician(): BelongsTo
    {
        return $this->belongsTo(CrewMember::class, 'technician_id');
    }

    /** @return HasMany<Loan, $this> */
    public function loans(): HasMany
    {
        return $this->hasMany(Loan::class)->latest();
    }

    public function isSigned(): bool
    {
        return $this->stage === 'done' && in_array($this->proof, ['code', 'centre'], true);
    }
}
