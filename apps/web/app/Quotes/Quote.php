<?php

declare(strict_types=1);

namespace App\Quotes;

use App\Shop\Vendor;
use App\Shop\VendorMember;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * A price that a vendor writes for one centre. All prices are with VAT, like in the store.
 *
 * @property string $id
 * @property int $number
 * @property string $ask_id
 * @property string $for_centre_id
 * @property string $centre_name
 * @property string $vendor_id
 * @property string $asked_by
 * @property string $need
 * @property array{address: string, person: string, phone: string, note: string} $delivery
 * @property ?string $owner_id
 * @property ?string $sent_by
 * @property string $stage asked, check, sent, accepted, no, declined, withdrawn or ended
 * @property int $version
 * @property ?int $total_cents
 * @property ?int $vat_cents
 * @property ?int $days
 * @property ?string $valid_until
 * @property ?string $words
 * @property ?string $reason
 * @property ?string $order_id
 * @property Carbon $answer_by
 * @property ?Carbon $sent_at
 * @property list<string> $told
 * @property Carbon $created_at
 * @property-read Vendor $vendor
 * @property-read ?VendorMember $owner
 * @property-read ?VendorMember $sender
 * @property-read Collection<int, QuoteLine> $lines
 */
final class Quote extends Model
{
    use HasUuids;

    public const array OPEN = ['asked', 'check', 'sent'];

    protected $fillable = ['ask_id', 'for_centre_id', 'centre_name', 'vendor_id', 'asked_by', 'need', 'delivery', 'owner_id', 'sent_by', 'stage', 'version', 'total_cents', 'vat_cents', 'days', 'valid_until', 'words', 'reason', 'order_id', 'answer_by', 'sent_at', 'told'];

    protected $attributes = ['stage' => 'asked', 'version' => 0, 'told' => '[]'];

    protected $hidden = ['asked_by'];

    protected function casts(): array
    {
        return ['number' => 'integer', 'version' => 'integer', 'delivery' => 'encrypted:array', 'total_cents' => 'integer', 'vat_cents' => 'integer', 'days' => 'integer', 'answer_by' => 'datetime', 'sent_at' => 'datetime', 'told' => 'array'];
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

    /** @return BelongsTo<VendorMember, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(VendorMember::class, 'owner_id');
    }

    /** @return BelongsTo<VendorMember, $this> */
    public function sender(): BelongsTo
    {
        return $this->belongsTo(VendorMember::class, 'sent_by');
    }

    /** @return HasMany<QuoteLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(QuoteLine::class)->orderBy('name')->orderBy('id');
    }

    /** @return Collection<int, QuoteLine> Lines of the newest version. Older ones stay, to see what was promised before. */
    public function current(): Collection
    {
        return $this->lines->where('version', $this->version)->values()->toBase();
    }
}
