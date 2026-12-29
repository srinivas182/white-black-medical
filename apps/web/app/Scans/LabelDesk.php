<?php

declare(strict_types=1);

namespace App\Scans;

use App\Activity\ActivityLog;
use App\Centres\StaffMember;
use App\Refusal;
use App\Scripts\ScriptCode;
use App\Shelf\ShelfItem;
use App\Shelf\ShelfPlace;
use App\Shelf\ShelfStock;
use App\Tenancy\CentreContext;
use Illuminate\Support\Facades\DB;

/** Own labels, their size, devices, and pairs of names. We drive no printer: the page has exactly the size that the hospital wrote. */
final readonly class LabelDesk
{
    /** Millimetres that the code and three lines of words need. */
    private const array LEAST = ['width' => 30, 'height' => 18];

    public function __construct(private ActivityLog $log, private CentreContext $context) {}

    /** The same thing of the same batch keeps its code, so an old label and a new one say the same. */
    public function thing(string $cupboard, string $stock, StaffMember $me): ScanLabel
    {
        $of = ShelfStock::query()->with('item')->where('place_id', $cupboard)->findOrFail($stock);

        return $this->once(['item_id' => $of->item_id, 'batch' => $of->batch, 'ends_on' => $of->ends_on], Codes::THING, $of->item->title(), $me);
    }

    public function cupboard(string $id, StaffMember $me): ScanLabel
    {
        $of = ShelfPlace::query()->whereNotNull('ward_id')->where('off', false)->findOrFail($id);

        return $this->once(['place_id' => $of->id], Codes::CUPBOARD, $of->name, $me);
    }

    /** @return array<string, mixed> What is printed */
    public function paper(string $id): array
    {
        $l = ScanLabel::query()->findOrFail($id);
        $item = $l->item_id === null ? null : ShelfItem::query()->findOrFail($l->item_id);

        return ['id' => $l->id, 'code' => $l->code, 'picture' => ScriptCode::draw($l->code), 'name' => $item === null ? ShelfPlace::query()->findOrFail((string) $l->place_id)->name : $item->title(), 'unit' => $item?->unit, 'batch' => $l->batch, 'ends' => $l->ends_on, 'cupboard' => $l->place_id, 'size' => $this->size()];
    }

    /** @return array{kind: string, width: int, height: int, margin: int, code: string} */
    public function size(): array
    {
        return (LabelSettings::query()->find($this->context->requireCentreId()) ?? new LabelSettings)->only(['kind', 'width', 'height', 'margin', 'code']);
    }

    /** @param  array{kind: string, width: int, height: int, margin: int, code: string}  $said */
    public function resize(array $said, StaffMember $me): void
    {
        foreach (self::LEAST as $side => $least) {
            $least <= $said[$side] - 2 * $said['margin'] || throw new Refusal("The label is too small with this edge. Between the edges there have to be {$least} millimetres, for the code and the words.");
        }

        (LabelSettings::query()->find($this->context->requireCentreId()) ?? new LabelSettings)->fill([...$said, 'made_by' => $me->id])->save();
        $this->log->centre($me, 'scan.size', ['what' => "{$said['width']} × {$said['height']} mm"]);
    }

    /** Paper and label in millimetres, as a file of its own. */
    public function css(): string
    {
        $s = $this->size();
        $in = $s['height'] - 2 * $s['margin'];
        $mm = fn (float $share): string => round($in * $share, 2).'mm';

        return ($s['kind'] === 'roll' ? "@page { size: {$s['width']}mm {$s['height']}mm; margin: 0; }" : '@page { margin: 10mm; }')."
@media print {
.own-label { box-sizing: border-box; width: {$s['width']}mm; height: {$s['height']}mm; padding: {$s['margin']}mm; overflow: hidden; ".($s['kind'] === 'roll' ? 'border: 0; break-after: page;' : 'border: 1px dashed #000; break-inside: avoid; float: left;')." }
.own-label .label-name { font-size: {$mm(0.17)}; line-height: 1.1; }
.own-label .label-words { font-size: {$mm(0.12)}; line-height: 1.2; }
.own-label .label-bars { height: {$mm(0.34)}; }
.own-label .label-square { width: {$mm(0.6)}; height: {$mm(0.6)}; }
}\n";
    }

    public function device(string $name, string $kind, string $key, StaffMember $me): void
    {
        ScanDevice::query()->where('off', false)->whereRaw('lower(name) = lower(?)', [$name])->exists() && throw new Refusal('A device with this name is there already.');
        ScanDevice::create(['name' => $name, 'kind' => $kind, 'key' => $key, 'made_by' => $me->id]);
        $this->log->centre($me, 'scan.device', ['what' => $name]);
    }

    public function deviceOff(string $id, StaffMember $me): void
    {
        $of = ScanDevice::query()->findOrFail($id);
        $of->update(['off' => true]);
        $this->log->centre($me, 'scan.device_off', ['what' => $of->name]);
    }

    public function pair(string $item, string $name, string $strength, string $source, string $key, StaffMember $me): void
    {
        $of = ShelfItem::query()->where('off', false)->whereNotNull('schedule')->findOrFail($item);

        if (ScanName::query()->where('key', $key)->exists()) {
            return;
        }

        ScanName::create(['item_id' => $of->id, 'name' => $name, 'strength' => $strength, 'source' => $source, 'key' => $key, 'made_by' => $me->id]);
        $this->log->centre($me, 'scan.pair', ['what' => $of->title(), 'as' => trim("{$name} {$strength}")]);
    }

    public function sign(string $id, StaffMember $me): void
    {
        DB::transaction(function () use ($id, $me): void {
            $of = ScanName::query()->lockForUpdate()->findOrFail($id);
            $of->off_at === null || throw new Refusal('This one does not count any more.');
            $of->signed_at === null || throw new Refusal('It is signed already.');
            $of->made_by !== $me->id || throw new Refusal('You wrote it. A second person has to sign it.');
            $of->update(['signed_by' => $me->id, 'signed_at' => now()]);
            $this->log->centre($me, 'scan.pair_signed', ['what' => ShelfItem::query()->findOrFail($of->item_id)->title(), 'as' => trim("{$of->name} {$of->strength}")]);
        });
    }

    public function unpair(string $id, StaffMember $me): void
    {
        $of = ScanName::query()->whereNull('off_at')->findOrFail($id);
        $of->update(['off_at' => now(), 'off_by' => $me->id]);
        $this->log->centre($me, 'scan.pair_off', ['what' => ShelfItem::query()->findOrFail($of->item_id)->title(), 'as' => trim("{$of->name} {$of->strength}")]);
    }

    /** @param  array<string, ?string>  $what */
    private function once(array $what, string $letter, string $words, StaffMember $me): ScanLabel
    {
        DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', ["labels:{$this->context->requireCentreId()}"]);
        $known = ScanLabel::query()->where($what)->first();

        if ($known !== null) {
            return $known;
        }

        do {
            $code = Codes::fresh($letter);
        } while (ScanLabel::query()->where('code', $code)->exists());

        $this->log->centre($me, 'scan.label', ['what' => $words]);

        return ScanLabel::create([...$what, 'code' => $code, 'key' => (string) str()->uuid(), 'made_by' => $me->id]);
    }
}
