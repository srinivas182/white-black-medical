<?php

declare(strict_types=1);

namespace App\Shop;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A company that sells to centres.
 *
 * @property string $id
 * @property int $number
 * @property string $country
 * @property string $name
 * @property string $company
 * @property string $company_number
 * @property ?string $vat_number
 * @property string $town
 * @property string $phone
 * @property string $about
 * @property int $return_days
 * @property list<string> $pay_ways
 * @property int $pay_days
 * @property int $answer_days Working days
 * @property string $news_pace first, normal or last
 * @property int $branch_hours Working hours
 * @property string $stage new, active, paused or refused
 * @property list<string> $checks
 * @property ?string $reason
 * @property ?Carbon $decided_at
 * @property Carbon $created_at
 */
final class Vendor extends Model
{
    use HasUuids;

    /** What HQ checks before a yes. The words are on the screen. */
    public const array CHECKS = ['company', 'person', 'agreement'];

    protected $fillable = ['country', 'name', 'company', 'company_number', 'vat_number', 'town', 'phone', 'about', 'return_days', 'pay_ways', 'pay_days', 'answer_days', 'branch_hours', 'news_pace', 'sales_discount', 'stage', 'checks', 'reason', 'decided_at'];

    protected $attributes = ['stage' => 'new', 'checks' => '[]', 'about' => '', 'return_days' => 14, 'pay_ways' => '[]', 'pay_days' => 30, 'answer_days' => 2, 'branch_hours' => 4, 'news_pace' => 'normal', 'reason' => null, 'decided_at' => null];

    protected function casts(): array
    {
        return ['checks' => 'array', 'return_days' => 'integer', 'pay_ways' => 'array', 'pay_days' => 'integer', 'answer_days' => 'integer', 'branch_hours' => 'integer', 'decided_at' => 'datetime'];
    }

    /** @return HasMany<VendorMember, $this> */
    public function members(): HasMany
    {
        return $this->hasMany(VendorMember::class)->oldest()->orderBy('id');
    }

    /** @return HasMany<Branch, $this> */
    public function branches(): HasMany
    {
        return $this->hasMany(Branch::class)->orderBy('name')->orderBy('id');
    }

    /** @return HasMany<Licence, $this> */
    public function licences(): HasMany
    {
        return $this->hasMany(Licence::class);
    }

    /** @return HasMany<Product, $this> */
    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }
}
