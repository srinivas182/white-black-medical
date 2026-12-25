<?php

declare(strict_types=1);

namespace App\Safety;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Something that centres must know now. No patient is named here.
 *
 * @property string $id
 * @property int $number
 * @property string $kind recall, privacy or news
 * @property ?string $vendor_id
 * @property ?string $product_id
 * @property ?string $product
 * @property ?string $batch Null: all of this product
 * @property string $title
 * @property string $words
 * @property string $todo
 * @property string $sender
 * @property Carbon $created_at
 */
final class SafetyNotice extends Model
{
    use HasUuids;

    public const null UPDATED_AT = null;

    protected $fillable = ['kind', 'vendor_id', 'product_id', 'product', 'batch', 'title', 'words', 'todo', 'sender'];

    protected $attributes = ['vendor_id' => null, 'product_id' => null, 'product' => null, 'batch' => null];

    /** @return HasMany<NoticeCentre, $this> */
    public function centres(): HasMany
    {
        return $this->hasMany(NoticeCentre::class, 'notice_id');
    }
}
