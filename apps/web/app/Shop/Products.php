<?php

declare(strict_types=1);

namespace App\Shop;

use App\Country\Country;
use App\Files\SafePicture;
use App\Identity\HqMember;
use App\Refusal;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Products of a vendor, and the answer of HQ. Words, photos and class need an answer. Price and stock do not.
 *
 * @phpstan-import-type Facts from Product
 */
final readonly class Products
{
    public const int PHOTOS = 5;

    public function __construct(private VendorLog $log, private Vendors $vendors, private StoreRules $rules) {}

    /**
     * @param  array<string, mixed>  $words  Everything of Facts without the photos
     * @param  array{price_cents: int, stock: string, days: int}  $offer
     */
    public function add(Vendor $vendor, array $words, array $offer, VendorMember $by): Product
    {
        /** @var Facts $wanted */
        $wanted = [...$words, 'photos' => []];
        $product = Product::create(['vendor_id' => $vendor->id, 'wanted' => $wanted, ...$offer, 'name' => $wanted['name'], 'group' => $wanted['group'], 'needs' => $this->needs($wanted)]);
        $this->log->add($vendor->id, $by, 'product.added', ['product' => $wanted['name']]);

        return $product;
    }

    /** @param  array<string, mixed>  $words */
    public function change(Product $product, array $words, VendorMember $by): Product
    {
        return $this->working($product, function (Product $p) use ($words, $by): void {
            /** @var Facts $wanted */
            $wanted = [...$words, 'photos' => $p->wanted['photos']];
            $this->put($p, $wanted);
            $this->log->add($p->vendor_id, $by, 'product.changed', ['product' => $wanted['name']]);
        });
    }

    /** Free at any time: a price or a stock that waits for HQ would be wrong for days. */
    public function offer(Product $product, int $cents, string $stock, int $days, VendorMember $by, ?bool $cold = null): void
    {
        $product = Product::query()->lockForUpdate()->findOrFail($product->id);

        if ($product->price_cents !== $cents) {
            $this->log->add($product->vendor_id, $by, 'product.price', ['product' => $product->wanted['name'], 'before' => (string) $product->price_cents, 'now' => (string) $cents]);
        }

        $product->update(['price_cents' => $cents, 'stock' => $stock, 'days' => $days, ...($cold === null ? [] : ['cold' => $cold])]);
    }

    public function addPhoto(Product $product, string $file): Product
    {
        $picture = SafePicture::open($file, 300)->within(1400, 1400)->jpg();

        return $this->working($product, function (Product $p) use ($picture): void {
            if (count($p->wanted['photos']) >= self::PHOTOS) {
                throw new Refusal('There is room for '.self::PHOTOS.' photos. Take one away first.');
            }

            $id = (string) str()->uuid7();
            DB::table('product_photos')->insert(['id' => $id, 'product_id' => $p->id, 'bytes' => strlen($picture), 'created_at' => now()]);
            $this->put($p, [...$p->wanted, 'photos' => [...$p->wanted['photos'], $id]]);
            $this->disk()->put($this->path($id), $picture) || throw new RuntimeException('The photo could not be stored.');
        });
    }

    /** Takes it away, or makes it the first one. */
    public function movePhoto(Product $product, string $photo, bool $away): Product
    {
        return $this->working($product, function (Product $p) use ($photo, $away): void {
            in_array($photo, $p->wanted['photos'], true) || abort(404);
            $rest = array_values(array_diff($p->wanted['photos'], [$photo]));
            $this->put($p, [...$p->wanted, 'photos' => $away ? $rest : [$photo, ...$rest]]);
            $this->clean($p);
        });
    }

    public function photo(string $id): ?string
    {
        return $this->disk()->get($this->path($id));
    }

    public function send(Product $product, VendorMember $by): void
    {
        $product = Product::query()->lockForUpdate()->findOrFail($product->id);

        if (! in_array($product->stage, ['draft', 'refused'], true)) {
            throw new Refusal('There is nothing new to send.');
        }

        if ($product->wanted['photos'] === []) {
            throw new Refusal('Add at least one photo. Centres want to see what they buy.');
        }

        foreach ($this->needs($product->wanted) as $kind) {
            if (! $this->has($product->vendor_id, $kind, ['waiting', 'approved'])) {
                throw new Refusal('For this product you need: '.$this->rules->licenceTitle($kind).'. Add it under Licences first.');
            }
        }

        $product->update(['stage' => 'waiting', 'reason' => null, 'sent_at' => now()]);
        $this->log->add($product->vendor_id, $by, 'product.sent', ['product' => $product->wanted['name']]);
    }

    /** Out of the store, or back in. */
    public function turn(Product $product, bool $off, VendorMember $by): void
    {
        $product->update(['off' => $off]);
        $this->log->add($product->vendor_id, $by, $off ? 'product.off' : 'product.on', ['product' => $product->wanted['name']]);
    }

    /** @param  string  $seen  The mark of what the HQ person read, so nobody approves words that changed in between */
    public function decide(Product $product, bool $yes, ?string $reason, string $seen, HqMember $by): void
    {
        $this->vendors->notOwn($product->vendor, $by);
        $product = Product::query()->with('vendor')->lockForUpdate()->findOrFail($product->id);

        if ($product->stage !== 'waiting' || $this->mark($product) !== $seen) {
            throw new Refusal('This product changed or was answered while you looked. Read it again.');
        }

        if ($yes) {
            $product->vendor->stage === 'active' || throw new Refusal('First answer the vendor. Then its products.');

            foreach ($this->needs($product->wanted) as $kind) {
                $this->has($product->vendor_id, $kind, ['approved']) || throw new Refusal('First check the licence of this vendor: '.$this->rules->licenceTitle($kind).'.');
            }

            $w = $product->wanted;
            $product->update(['stage' => 'approved', 'reason' => null, 'shown' => $w, 'approved_at' => $product->approved_at ?? now(), 'name' => $w['name'], 'group' => $w['group'], 'needs' => $this->needs($w),
                'search' => mb_strtolower(implode(' ', [$w['name'], $w['brand'], $w['code'], $w['words'], $this->rules->groupTitle($w['group']), $product->vendor->name]))]);
            $this->clean($product);
        } else {
            $product->update(['stage' => 'refused', 'reason' => $reason]);
        }

        $this->log->add($product->vendor_id, $by, $yes ? 'product.approved' : 'product.refused', ['product' => $product->wanted['name']]);
    }

    public function mark(Product $product): string
    {
        return substr(hash('sha256', json_encode($product->wanted, JSON_THROW_ON_ERROR)), 0, 16);
    }

    /** @param  callable(Product): void  $work */
    private function working(Product $product, callable $work): Product
    {
        return DB::transaction(function () use ($product, $work): Product {
            $fresh = Product::query()->lockForUpdate()->findOrFail($product->id);

            if ($fresh->stage === 'waiting') {
                throw new Refusal('We are checking this product now. You can change it after our answer. Price and stock you can change at any time.');
            }

            $work($fresh);

            return $fresh;
        });
    }

    /** @param  Facts  $wanted */
    private function put(Product $p, array $wanted): void
    {
        $p->wanted = $wanted;

        // The copies for searching belong to what centres see.
        if ($p->shown === null) {
            $p->fill(['name' => $wanted['name'], 'group' => $wanted['group'], 'needs' => $this->needs($wanted)]);
        }

        // Compared without the order of the keys, because the database does not keep it.
        $p->stage = $p->shown == $wanted ? 'approved' : ($p->stage === 'refused' ? 'refused' : 'draft');
        $p->save();
    }

    /**
     * @param  Facts  $wanted
     * @return list<string>
     */
    private function needs(array $wanted): array
    {
        return $this->rules->needs($wanted['kind'], $wanted['radiation']);
    }

    /** @param  list<string>  $stages */
    private function has(string $vendorId, string $kind, array $stages): bool
    {
        return Licence::query()->where(['vendor_id' => $vendorId, 'kind' => $kind])->whereIn('stage', $stages)->where('ends_on', '>=', now(Country::zone())->toDateString())->exists();
    }

    /** Photos that neither face uses. */
    private function clean(Product $p): void
    {
        $used = [...$p->wanted['photos'], ...($p->shown['photos'] ?? [])];

        foreach (DB::table('product_photos')->where('product_id', $p->id)->whereNotIn('id', $used)->pluck('id') as $id) {
            $this->disk()->delete($this->path($id));
            DB::table('product_photos')->where('id', $id)->delete();
        }
    }

    private function path(string $photo): string
    {
        return "shop/{$photo}.jpg";
    }

    private function disk(): Filesystem
    {
        return Storage::disk(config()->string('platform.shop_disk'));
    }
}
