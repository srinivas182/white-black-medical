<?php

declare(strict_types=1);

namespace App\Scans;

use App\Access\Ability;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Patients\Patient;
use App\Shelf\ShelfItem;
use App\Updates\Updates;
use App\Wards\BandSettings;
use App\Wards\NewsReport;
use App\Wards\Stay;
use App\Wards\WardGate;
use App\WardStock\CupboardDesk;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Scanning on the ward, how it goes, and if the devices can be trusted. */
final readonly class ScanPages
{
    /** Days in the chart. */
    private const int DAYS = 14;

    public function __construct(private LabelDesk $labels, private TestSheet $sheet, private WardGate $gate, private CupboardDesk $cupboards, private Updates $updates) {}

    /** @return array<string, mixed> The page with one field */
    public function scan(Centre $centre, StaffMember $me): array
    {
        $today = Country::of($centre->country)->today();
        $mine = WardScan::query()->where('made_by', $me->id)->where('created_at', '>=', $today)->get(['id', 'stay_id', 'result', 'stopped'])->toBase();

        return ['mine' => ['scans' => $mine->count(), 'patients' => $mine->pluck('stay_id')->filter()->unique()->count(), 'fits' => $mine->where('result', 'fits')->count(), 'stopped' => $mine->where('stopped', true)->count()], 'medicines' => $this->updates->has('stay-medicines', $centre), 'can' => $this->can($centre, $me)];
    }

    /** @return array<string, mixed> Devices, labels, pairs and what was stopped */
    public function setup(Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $names = $this->names();
        $from = $country->today()->subDays(self::DAYS - 1);
        $scans = WardScan::query()->where('created_at', '>=', $from)->orderByDesc('created_at')->orderByDesc('id')->get()->toBase();
        $can = $this->can($centre, $me);
        $band = BandSettings::query()->find($centre->id);
        $items = ShelfItem::query()->whereNotNull('schedule')->where('off', false)->orderByRaw('lower(name)')->orderBy('id')->get();
        $pairs = ScanName::query()->whereNull('off_at')->orderByRaw('signed_at is null desc')->orderByDesc('created_at')->orderByDesc('id')->get();
        $titles = ShelfItem::query()->whereIn('id', $pairs->pluck('item_id')->merge($scans->pluck('item_id'))->filter()->unique())->get()->keyBy('id');

        return [
            'me' => $me->id, 'can' => $can, 'enough' => TestSheet::ENOUGH, 'size' => $this->labels->size(), 'band' => $band?->tested_at === null ? null : $this->time($band->tested_at, $country),
            'devices' => array_values(ScanDevice::query()->where('off', false)->orderByRaw('lower(name)')->orderBy('id')->get()->map(fn (ScanDevice $d): array => ['id' => $d->id, 'name' => $d->name, 'kind' => $d->kind, ...$this->tests($d, $country)])->all()),
            'pairs' => array_values($pairs->map(fn (ScanName $n): array => ['id' => $n->id, 'item' => $titles[$n->item_id]->title(), 'name' => $n->name, 'strength' => $n->strength, 'source' => $n->source, 'by' => (string) $names->get($n->made_by), 'mine' => $n->made_by === $me->id, 'at' => $this->time($n->created_at, $country),
                'signed' => $n->signed_at === null ? null : ['by' => (string) $names->get((string) $n->signed_by), 'at' => $this->time($n->signed_at, $country)]])->all()),
            'items' => $can['pairs'] ? array_values($items->map(fn (ShelfItem $i): array => ['id' => $i->id, 'name' => $i->title()])->all()) : [],
            'numbers' => ['scans' => $scans->count(), 'fits' => $scans->where('result', 'fits')->count(), 'stopped' => $scans->where('stopped', true)->count(), 'unread' => $scans->whereIn('result', ['nothing', 'no_thing', 'no_band'])->count()],
            'chart' => $this->past($scans, $from, $country), 'stops' => $this->stops($scans, $titles, $names, $centre, $me, $country),
        ];
    }

    /** @return array<string, mixed> One device and the sheet */
    public function test(string $device, ?string $before, Centre $centre): array
    {
        $d = ScanDevice::query()->where('off', false)->where('kind', '<>', 'printer')->findOrFail($device);

        return ['id' => $d->id, 'name' => $d->name, 'kind' => $d->kind, 'enough' => TestSheet::ENOUGH, 'next' => TestSheet::next($before), ...$this->tests($d, Country::of($centre->country)),
            'kinds' => array_map(fn (array $c): string => $c['kind'], TestSheet::codes()), 'printers' => array_values(ScanDevice::query()->where(['off' => false, 'kind' => 'printer'])->orderByRaw('lower(name)')->orderBy('id')->get()->map(fn (ScanDevice $p): array => ['id' => $p->id, 'name' => $p->name])->all())];
    }

    /** @return array{row: int, right: int, other: int, unread: int, last: ?string, by: array<string, array{right: int, unread: int}>} */
    private function tests(ScanDevice $d, Country $country): array
    {
        $all = ScanTest::query()->where($d->kind === 'printer' ? 'printer_id' : 'device_id', $d->id)->get(['id', 'kind', 'result', 'created_at'])->toBase();
        $by = [];

        foreach (['band', 'square', 'label', 'box'] as $kind) {
            $of = $all->where('kind', $kind);
            $by[$kind] = ['right' => $of->where('result', 'right')->count(), 'unread' => $of->where('result', 'unread')->count()];
        }

        $last = $all->max('created_at');

        return ['row' => $d->kind === 'printer' ? 0 : $this->sheet->row($d->id), 'right' => $all->where('result', 'right')->count(), 'other' => $all->where('result', 'other')->count(), 'unread' => $all->where('result', 'unread')->count(), 'last' => $last instanceof Carbon ? $this->time($last, $country) : null, 'by' => $by];
    }

    /**
     * @param  Collection<int, WardScan>  $scans
     * @return array{labels: list<string>, fine: list<int>, stopped: list<int>}
     */
    private function past(Collection $scans, Carbon $from, Country $country): array
    {
        $days = $scans->groupBy(fn (WardScan $s): string => $s->created_at->copy()->setTimezone($country->timezone)->toDateString());
        $out = ['labels' => [], 'fine' => [], 'stopped' => []];

        for ($i = 0; $i < self::DAYS; $i++) {
            $day = $from->copy()->addDays($i);
            $of = $days->get($day->toDateString()) ?? new Collection;
            $out['labels'][] = $day->format('j M');
            $out['fine'][] = $of->where('stopped', false)->count();
            $out['stopped'][] = $of->where('stopped', true)->count();
        }

        return $out;
    }

    /**
     * The newest ones, only for people who care for this patient.
     *
     * @param  Collection<int, WardScan>  $scans
     * @param  \Illuminate\Database\Eloquent\Collection<string, ShelfItem>  $titles
     * @param  Collection<array-key, string>  $names
     * @return list<array<string, mixed>>
     */
    private function stops(Collection $scans, $titles, Collection $names, Centre $centre, StaffMember $me, Country $country): array
    {
        $of = $scans->where('stopped', true)->take(60)->values();
        $stays = Stay::query()->whereIn('id', $of->pluck('stay_id')->filter()->unique())->get()->keyBy('id');
        $people = $me->may(Ability::ScanOnWards) ? Patient::query()->withoutGlobalScope('real')->whereIn('id', $of->pluck('patient_id')->filter()->unique())->get()->keyBy('id') : new Collection;

        return array_values($of->map(fn (WardScan $s): array => ['id' => $s->id, 'at' => $this->time($s->created_at, $country), 'result' => $s->result, 'by' => (string) $names->get($s->made_by), 'thing' => $s->item_id === null ? null : $titles->get($s->item_id)?->title(),
            'patient' => $s->stay_id !== null && $stays->has($s->stay_id) && $this->gate->shows($centre, $me, NewsReport::ward($stays[$s->stay_id])) ? $people->get((string) $s->patient_id)?->name() : null])->all());
    }

    /** @return array{scan: bool, setup: bool, pairs: bool, sign: bool, take: bool} */
    private function can(Centre $centre, StaffMember $me): array
    {
        return ['scan' => $me->may(Ability::ScanOnWards), 'setup' => $me->may(Ability::SetUpScans), 'pairs' => $me->may(Ability::WriteScanNames), 'sign' => $me->may(Ability::WriteScanNames) || $me->may(Ability::OrderStayMedicines), 'take' => $me->may(Ability::UseCupboards) && $this->cupboards->on($centre)];
    }

    /** @return Collection<array-key, string> */
    private function names(): Collection
    {
        return StaffMember::query()->orderBy('id')->get()->toBase()->pluck('name', 'id');
    }

    private function time(Carbon $at, Country $country): string
    {
        return $at->copy()->setTimezone($country->timezone)->format('Y-m-d H:i');
    }
}
