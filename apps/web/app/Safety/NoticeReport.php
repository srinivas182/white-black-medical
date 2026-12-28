<?php

declare(strict_types=1);

namespace App\Safety;

use App\Backup\Backup;
use App\Backup\RestoreTest;
use App\Centres\Centre;
use App\Country\Country;
use App\Shop\Product;
use App\Shop\Vendor;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Notices as the sender sees them, and the safety page of HQ. */
final readonly class NoticeReport
{
    /** A backup each night, and a bit of patience. */
    public const int BACKUP_HOURS = 26;

    public const int TEST_DAYS = 31;

    /** What HQ people opened that belongs to somebody else. */
    private const array READING = ['look.opened' => 'looked inside a centre', 'look.asked' => 'asked to look inside a centre', 'order.read' => 'opened an order', 'help.answered' => 'answered a question'];

    public static function backupIsFresh(): bool
    {
        return Backup::query()->where('state', 'made')->where('created_at', '>', now()->subHours(self::BACKUP_HOURS))->exists();
    }

    public static function restoreIsProven(): bool
    {
        return (bool) RestoreTest::query()->where('created_at', '>', now()->subDays(self::TEST_DAYS))->latest()->first()?->ok;
    }

    public function waiting(): int
    {
        return (self::backupIsFresh() ? 0 : 1) + (self::restoreIsProven() ? 0 : 1);
    }

    /** @return array<string, mixed> */
    public function vendorPage(Vendor $v): array
    {
        return [
            'recalls' => $this->notices(['vendor_id' => $v->id], false),
            'products' => array_values($v->products()->whereNotNull('shown')->orderBy('name')->get()->map(fn (Product $p): array => ['id' => $p->id, 'name' => $p->name, 'batches' => DB::table('order_lines')->where('product_id', $p->id)->whereNotNull('batch')->distinct()->orderBy('batch')->limit(100)->pluck('batch')->all()])->all()),
        ];
    }

    /** @return array<string, mixed> */
    public function hqPage(string $find): array
    {
        $backups = Backup::query()->latest()->orderByDesc('id')->limit(30)->get();
        $tests = RestoreTest::query()->with('backup')->latest()->orderByDesc('id')->limit(10)->get();
        $last = $backups->firstWhere('state', 'made');
        $sizes = $backups->where('state', 'made')->take(14)->reverse()->values();
        $looks = fn () => DB::table('hq_activities')->whereIn('action', array_keys(self::READING))->where('created_at', '>=', now()->subDays(30));
        $like = '%'.addcslashes($find, '%_\\').'%';

        return [
            'backup' => [
                'fresh' => self::backupIsFresh(), 'proven' => self::restoreIsProven(), 'last' => $last === null ? null : $this->time($last->created_at), 'failed' => ($newest = $backups->first())?->state === 'failed' ? $newest->reason : null,
                'missing' => $last === null ? 0 : $last->files['missing'], 'sizes' => ['labels' => $sizes->map(fn (Backup $b): string => $b->created_at->copy()->setTimezone(Country::zone())->format('j M'))->all(), 'values' => $sizes->map(fn (Backup $b): int => (int) round($b->bytes / 1_048_576))->all()],
                'tests' => array_values($tests->map(fn (RestoreTest $t): array => ['id' => $t->id, 'at' => $this->time($t->created_at), 'of' => $this->time($t->backup->created_at), 'ok' => $t->ok, 'seconds' => $t->seconds, 'checks' => $t->checks])->all()),
            ],
            'notices' => $this->notices([], true),
            'count' => Centre::query()->where('status', 'active')->count(),
            // Searched on the server: there can be a hundred thousand of them.
            'centres' => $find === '' ? [] : array_values(Centre::query()->where('status', 'active')->where('name', 'ilike', $like)->orderBy('name')->limit(20)->get(['id', 'name'])->map(fn (Centre $c): array => ['id' => $c->id, 'name' => $c->name])->all()),
            'products' => $find === '' ? [] : array_values(Product::query()->with('vendor')->whereNotNull('shown')->where('name', 'ilike', $like)->orderBy('name')->limit(20)->get()->map(fn (Product $p): array => ['id' => $p->id, 'name' => $p->name.', '.$p->vendor->name])->all()),
            'reads' => array_values($looks()->orderByDesc('id')->limit(20)->get()->map(fn (object $r): array => ['id' => (int) $r->id, 'actor' => (string) $r->actor, 'what' => self::READING[$r->action].$this->about((string) $r->details), 'at' => $this->time(new Carbon((string) $r->created_at))])->all()),
            'looks' => $looks()->count(),
            'readers' => array_values($looks()->selectRaw('actor, count(*) as n')->groupBy('actor')->orderByDesc('n')->limit(8)->get()->map(fn (object $r): array => ['name' => (string) $r->actor, 'value' => (int) $r->n])->all()),
        ];
    }

    /**
     * @param  array<string, string>  $of
     * @return list<array<string, mixed>>
     */
    private function notices(array $of, bool $withNames): array
    {
        $found = SafetyNotice::query()->with('centres')->where($of)->latest()->orderByDesc('number')->limit(50)->get();
        $names = $withNames ? Centre::query()->whereKey($found->flatMap(fn (SafetyNotice $n) => $n->centres->whereNull('done_at')->pluck('for_centre_id'))->unique()->all())->pluck('name', 'id') : collect();

        return array_values($found->map(fn (SafetyNotice $n): array => [
            'id' => $n->id, 'number' => $n->number, 'kind' => $n->kind, 'title' => $n->title, 'batch' => $n->batch, 'from' => $n->sender, 'words' => $n->words, 'at' => $this->time($n->created_at),
            'sent' => $n->centres->count(), 'seen' => $n->centres->whereNotNull('seen_at')->count(), 'done' => $n->centres->whereNotNull('done_at')->count(), 'bought' => (int) $n->centres->sum('bought'), 'found' => (int) $n->centres->sum('found'),
            // HQ can call them. A vendor sees numbers only.
            'silent' => array_values($n->centres->whereNull('done_at')->take(20)->map(fn (NoticeCentre $c): string => (string) ($names[$c->for_centre_id] ?? ''))->filter()->all()),
        ])->all());
    }

    private function about(string $details): string
    {
        $d = json_decode($details, true);

        return isset($d['centre']) ? ': '.$d['centre'].(isset($d['what']) ? ', '.$d['what'] : '') : (isset($d['number']) ? ', number '.$d['number'] : '');
    }

    private function time(Carbon $at): string
    {
        return $at->copy()->setTimezone(Country::zone())->format('j M, H:i');
    }
}
