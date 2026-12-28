<?php

declare(strict_types=1);

namespace App\Safety;

use App\Activity\ActivityLog;
use App\Buying\OrderLine;
use App\Care\Treatment;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Identity\HqMember;
use App\Patients\Patient;
use App\Refusal;
use App\Shop\Product;
use App\Shop\VendorLog;
use App\Shop\VendorMember;
use Illuminate\Support\Collection;

/** Tells centres what they must know now: a batch that is called back, or a breach at HQ. Each centre has to answer. */
final readonly class NoticeDesk
{
    /** Treatments that are opened to find a batch. More would make the page slow. */
    private const int MOST = 20_000;

    public function __construct(private ActivityLog $log, private VendorLog $vendorLog) {}

    /** Without a batch it is about all of this product, and it leaves the store. */
    public function recall(Product $product, ?string $batch, string $why, string $todo, VendorMember|HqMember $by): SafetyNotice
    {
        $product = Product::query()->with('vendor')->lockForUpdate()->findOrFail($product->id);
        $name = $product->shown['name'] ?? $product->wanted['name'];

        if (SafetyNotice::query()->where(['kind' => 'recall', 'product_id' => $product->id])->get()->contains(fn (SafetyNotice $n): bool => $n->batch === null || self::plain($n->batch) === self::plain($batch))) {
            throw new Refusal('This was called back already.');
        }

        $notice = SafetyNotice::create(['kind' => 'recall', 'vendor_id' => $product->vendor_id, 'product_id' => $product->id, 'product' => $name, 'batch' => $batch, 'title' => 'Do not use: '.$name, 'words' => $why, 'todo' => $todo, 'sender' => $by instanceof VendorMember ? $product->vendor->name : 'Black and White Medicals'])->refresh();
        $batch === null && $product->update(['off' => true]);
        $this->vendorLog->add($product->vendor_id, $by, 'recall.started', ['product' => $name, 'batch' => $batch ?? 'all']);

        foreach ($this->buyers($product->id, $batch) as $centreId => $lines) {
            $this->deliver($notice, $centreId, (int) $lines->sum('amount'), $batch === null || $lines->contains(fn (OrderLine $l): bool => self::holds($l->batch, $batch)), array_values($lines->map(fn (OrderLine $l): string => (string) $l->getAttribute('request'))->all()));
        }

        return $notice;
    }

    /**
     * HQ works for the centres. After a breach at HQ the law wants that each centre hears it at once.
     *
     * @param  list<string>  $centreIds  Empty: all
     */
    public function fromHq(string $kind, string $title, string $words, string $todo, array $centreIds, HqMember $by): SafetyNotice
    {
        $centres = Centre::query()->where('status', 'active')->when($centreIds !== [], fn ($q) => $q->whereKey($centreIds))->pluck('id');

        if ($centres->isEmpty()) {
            throw new Refusal('Choose at least one centre.');
        }

        $notice = SafetyNotice::create(['kind' => $kind, 'title' => $title, 'words' => $words, 'todo' => $todo, 'sender' => 'Black and White Medicals'])->refresh();
        $this->log->hq($by, 'notice.sent', ['number' => (string) $notice->number, 'title' => $title, 'centres' => (string) $centres->count()]);

        foreach ($centres as $id) {
            $this->deliver($notice, $id);
        }

        return $notice;
    }

    public function seen(NoticeCentre $place, StaffMember $by): void
    {
        if ($place->seen_at === null) {
            $place->update(['seen_at' => now()]);
            $this->log->centre($by, 'notice.seen', ['number' => (string) $place->notice->number]);
        }
    }

    public function answer(NoticeCentre $place, ?int $found, StaffMember $by): void
    {
        $place = NoticeCentre::query()->with('notice')->lockForUpdate()->findOrFail($place->id);

        if ($place->done_at !== null) {
            throw new Refusal('Somebody has answered already.');
        }

        if ($place->notice->kind === 'recall' && $found === null) {
            throw new Refusal('Say how many you put aside. Type 0 if none are left.');
        }

        $place->update(['done_at' => now(), 'found' => $found]);
        $this->log->centre($by, 'notice.done', ['number' => (string) $place->notice->number, 'found' => (string) ($found ?? '')]);
    }

    /** Nobody may send what was called back. */
    public static function calledBack(string $productId, ?string $batch): bool
    {
        return SafetyNotice::query()->where(['kind' => 'recall', 'product_id' => $productId])->get()->contains(fn (SafetyNotice $n): bool => $n->batch === null || self::holds($batch, $n->batch));
    }

    /** A line of an order can hold more than one batch: "A1, B2". */
    public static function holds(?string $batches, string $wanted): bool
    {
        return $batches !== null && in_array(self::plain($wanted), array_map(self::plain(...), [$batches, ...explode(',', $batches)]), true);
    }

    /**
     * Patients of this centre whose treatment names the batch. Neither the vendor nor HQ ever sees this.
     *
     * @return list<array{id: string, name: string, what: string, day: string}>
     */
    public function patients(string $batch): array
    {
        $undone = Treatment::query()->whereNotNull('undoes_id')->pluck('undoes_id')->flip();
        $found = Treatment::query()->whereNull('undoes_id')->where('created_at', '>=', now()->subYears(2))->latest()->orderByDesc('id')->limit(self::MOST)->lazy(500)
            ->filter(fn (Treatment $t): bool => ! $undone->has($t->id) && collect($t->items)->contains(fn (array $i): bool => $i['batch'] !== '' && self::plain($i['batch']) === self::plain($batch)))->collect();
        $names = Patient::query()->whereKey($found->pluck('patient_id')->unique()->all())->get()->keyBy('id');

        return array_values($found->filter(fn (Treatment $t): bool => $names->has($t->patient_id))->map(fn (Treatment $t): array => ['id' => $t->patient_id, 'name' => $names[$t->patient_id]->name(), 'what' => implode(', ', array_column(array_filter($t->items, fn (array $i): bool => self::plain($i['batch']) === self::plain($batch)), 'name')), 'day' => $t->created_at->copy()->setTimezone(Country::zone())->toDateString()])->all());
    }

    /** "Lot 7a" and "LOT-7A" are the same box. */
    public static function plain(?string $batch): string
    {
        return mb_strtoupper((string) preg_replace('/[^\p{L}\p{N}]/u', '', $batch ?? ''));
    }

    /**
     * Who got it, or may have got it because the vendor wrote no batch.
     *
     * @return Collection<string, Collection<int, OrderLine>>
     */
    private function buyers(string $productId, ?string $batch): Collection
    {
        return OrderLine::query()->join('orders', 'orders.id', '=', 'order_lines.order_id')->where('order_lines.product_id', $productId)->whereNotNull('orders.sent_at')->orWhere(fn ($q) => $q->where('order_lines.product_id', $productId)->where('orders.stage', 'received'))
            ->get(['order_lines.*', 'orders.for_centre_id as centre', 'orders.request_id as request'])->toBase()
            ->filter(fn (OrderLine $l): bool => $batch === null || $l->batch === null || self::holds($l->batch, $batch))->groupBy(fn (OrderLine $l): string => (string) $l->getAttribute('centre'));
    }

    /** @param  list<string>  $requests */
    private function deliver(SafetyNotice $notice, string $centreId, ?int $bought = null, bool $certain = true, array $requests = []): void
    {
        NoticeCentre::create(['notice_id' => $notice->id, 'for_centre_id' => $centreId, 'bought' => $bought, 'certain' => $certain]);
        TellCentre::dispatch($notice->id, $centreId, $requests);
    }
}
