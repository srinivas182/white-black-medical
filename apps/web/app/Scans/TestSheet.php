<?php

declare(strict_types=1);

namespace App\Scans;

use App\Activity\ActivityLog;
use App\Centres\StaffMember;
use App\Refusal;
use App\Scripts\ScriptCode;
use App\Shelf\ShelfItem;
use App\Wards\StayBand;
use Illuminate\Support\Facades\DB;

/** Twelve codes on paper that belong to nobody. The page says which one comes next, and counts how often the scanner got it right. */
final readonly class TestSheet
{
    /** Our own finish line: so many in a row without one that was read as something else. */
    public const int ENOUGH = 200;

    public function __construct(private ActivityLog $log) {}

    /** @return array<int, array{kind: string, code: string}> The number on the sheet, how it is printed, and what stands in it */
    public static function codes(): array
    {
        $out = [];

        foreach ([1 => ['band', '0482915736'], 2 => ['square', '0619372485'], 3 => ['label', Codes::with(Codes::THING, '01273648')], 4 => ['box', self::box('0299999000010', 'TEST1')], 5 => ['band', '0739164258'], 6 => ['square', '0915736428'],
            7 => ['label', Codes::with(Codes::CUPBOARD, '05839172')], 8 => ['box', self::box('0299999000027', 'TEST22', true)], 9 => ['band', '0371948265'], 10 => ['square', '0264819573'], 11 => ['label', Codes::with(Codes::THING, '09174628')], 12 => ['box', self::box('0299999000133', 'A-303', true)]] as $n => [$kind, $code]) {
            $out[$n] = ['kind' => $kind, 'code' => $code];
        }

        return $out;
    }

    /** @return list<array{n: string, kind: string, code: string, picture: ?string}> */
    public static function paper(): array
    {
        return array_map(fn (int $n, array $c): array => ['n' => (string) $n, ...$c, 'picture' => in_array($c['kind'], ['square', 'box'], true) ? ScriptCode::draw($c['code']) : null], array_keys(self::codes()), array_values(self::codes()));
    }

    /** @return array{result: string, got: ?string} Got: the number of another code of the sheet */
    public function scan(string $device, ?string $printer, string $n, string $raw, string $key, StaffMember $me): array
    {
        $codes = self::codes();
        $want = $codes[(int) $n] ?? throw new Refusal('This number is not on the sheet.');
        $on = ScanDevice::query()->where('off', false)->where('kind', '<>', 'printer')->findOrFail($device);
        $by = $printer === null ? null : ScanDevice::query()->where(['off' => false, 'kind' => 'printer'])->findOrFail($printer)->id;
        $read = Codes::read($raw);

        // A real band or a box from the shelf must not stay in the list of tests.
        if (match ($read->kind) {
            'band' => StayBand::query()->where('code', $read->code)->exists(), 'label', 'cupboard' => ScanLabel::query()->where('code', $read->code)->exists(), 'box' => ShelfItem::query()->where('code', $read->code)->exists(), default => false,
        }) {
            throw new Refusal('This is not a code of the test sheet. Scan only the sheet here. Nothing was written down.');
        }

        $same = fn (string $code): bool => self::same(Codes::read($code), $read);
        $other = array_find_key($codes, fn (array $c): bool => $same($c['code']));
        // Somebody scanned another square of the sheet: a hand, not the scanner. A code that nobody printed is the scanner.
        $result = $same($want['code']) ? 'right' : ($other !== null ? 'other' : 'unread');

        DB::transaction(function () use ($key, $on, $by, $want, $n, $raw, $result, $me): void {
            ScanTest::query()->where('key', $key)->exists() || ScanTest::create(['key' => $key, 'made_by' => $me->id, 'device_id' => $on->id, 'printer_id' => $by, 'kind' => $want['kind'], 'want' => (string) $n, 'got' => mb_substr($raw, 0, 200), 'result' => $result]);
        });
        $result === 'right' && $this->row($on->id) === self::ENOUGH && $this->log->centre($me, 'scan.enough', ['what' => $on->name]);

        return ['result' => $result, 'got' => $result === 'other' ? (string) $other : null];
    }

    /** Right ones since the last one that was read as something else. */
    public function row(string $device): int
    {
        $last = ScanTest::query()->where(['device_id' => $device, 'result' => 'unread'])->max('created_at');

        return ScanTest::query()->where(['device_id' => $device, 'result' => 'right'])->when($last, fn ($q) => $q->where('created_at', '>', $last))->count();
    }

    /** Another one than before, so nobody scans the same square again and again. */
    public static function next(?string $before): string
    {
        return (string) collect(array_keys(self::codes()))->map(strval(...))->reject(fn (string $n): bool => $n === $before)->random();
    }

    private static function same(Codes $a, Codes $b): bool
    {
        return $a->kind === $b->kind && $a->code === $b->code && $a->batch === $b->batch && $a->endsOn === $b->endsOn;
    }

    /** Long: the batch stands in the middle, and only an invisible sign says where it ends. Some scanners drop that sign. */
    private static function box(string $thirteen, string $batch, bool $long = false): string
    {
        $last = array_find(range(0, 9), fn (int $d): bool => Codes::addsUp($thirteen.$d));

        return "01{$thirteen}{$last}".($long ? "10{$batch}\x1d17351231" : "1735123110{$batch}");
    }
}
