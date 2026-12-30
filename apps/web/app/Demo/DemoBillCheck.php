<?php

declare(strict_types=1);

namespace App\Demo;

use App\BillCheck\BillName;
use App\BillCheck\BillSide;
use App\BillCheck\BillSideReason;
use App\BillCheck\CheckDesk;
use App\BillCheck\Compare;
use App\BillCheck\PriceFix;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\StayFinal\FinalDesk;
use App\StayFinal\Found;
use App\StayFinal\StayFinal;
use App\Updates\Update;
use App\Updates\Updates;
use App\Wards\StayItem;
use App\Wards\StayList;
use App\Wards\StayListPrice;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Bills of an old system that never existed, beside ours. After DemoStayFinal. Every price and every person is made up. */
final readonly class DemoBillCheck
{
    public function __construct(private Updates $updates, private DemoStayFinal $stays, private FinalDesk $finals, private Found $found) {}

    public function fill(Centre $centre, StaffMember $owner, Country $country): void
    {
        DB::select("select pg_advisory_xact_lock(hashtext('demo:updates'))");
        $row = Update::query()->firstOrNew(['key' => CheckDesk::UPDATE], ['percent' => 0, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
        $row->state === 'done' || $row->fill(['state' => 'running', 'first' => [...$row->first, $centre->id]])->save();
        $this->updates->forget();
        $all = StaffMember::query()->where('status', 'active')->orderBy('id')->get();
        $clerk = $all->firstWhere('name', 'Bella Mokoena') ?? $owner;
        $list = StayList::query()->whereNull('scheme')->where('state', 'agreed')->orderBy('starts_on')->firstOrFail();
        $prices = StayListPrice::query()->where('list_id', $list->id)->pluck('cents', 'item_id');
        $names = StayItem::query()->pluck('name', 'id');
        $night = (string) StayItem::query()->where('name', 'like', '%Ward A%')->orderBy('id')->firstOrFail()->id;
        $other = (string) StayItem::query()->where('name', 'like', '%Ward B%')->orderBy('id')->firstOrFail()->id;
        // First and last name, birth date, sex, hours in Ward A, days ago, and what the old system says.
        $people = [
            ['Lwazi', 'Mthembu', '1972-04-09', 'male', 48, 24, 'same'], ['Anna', 'Fourie', '1958-12-01', 'female', 72, 22, 'theirs'], ['Sibusiso', 'Zulu', '1990-07-14', 'male', 48, 17, 'same'], ['Fatima', 'Jacobs', '1983-10-30', 'female', 24, 15, 'same'],
            ['Peter', 'Naidoo', '1966-02-21', 'male', 48, 9, 'price'], ['Grace', 'Mabaso', '1979-09-05', 'female', 72, 6, 'price'], ['Themba', 'Nkosi', '1988-01-18', 'male', 48, 3, 'price'], ['Zodwa', 'Cele', '1994-06-11', 'female', 24, 2, 'todo'],
        ];

        foreach ($people as [$first, $last, $born, $sex, $hours, $days, $what]) {
            $gone = $days * 24;
            $stay = $this->stays->stay($first, $last, $born, $sex, [['Ward A', $gone + $hours, $gone]], '', $owner);
            $lines = [];

            foreach ($this->found->of($stay, $centre, $country)['counts'] as $id => $n) {
                $lines[] = ['item' => $id, 'count' => $n, 'why' => ''];
            }

            $this->finals->write($stay->id, ['list' => $list->id, 'lines' => $lines, 'left' => [], 'words' => null, 'key' => (string) str()->uuid()], $centre, $clerk);

            if ($what === 'todo') {
                continue;
            }

            $theirs = array_map(fn (array $l): array => ['words' => mb_strtoupper((string) $names[$l['item']]), 'count' => $l['count'], 'cents' => $l['count'] * ((int) $prices[$l['item']] + ($what === 'price' && $l['item'] === $night ? 15_050 : 0)), 'item' => $l['item']], $lines);
            $what === 'theirs' && $theirs[] = ['words' => 'TELEPHONE', 'count' => 1, 'cents' => 4_500, 'item' => null];
            $side = new BillSide(['stay_id' => $stay->id, 'lines' => $theirs, 'total_cents' => array_sum(array_column($theirs, 'cents')), 'key' => (string) str()->uuid(), 'made_by' => $clerk->id]);
            $side->created_at = Carbon::now()->subDays(max(0, $days - 1));
            $side->save();

            if ($what === 'theirs') {
                $ours = StayFinal::query()->where('stay_id', $stay->id)->whereNull('off_at')->sole();
                $row = array_find(Compare::of($ours->lines, $theirs), fn (array $r): bool => $r['state'] === 'theirs');
                $row === null || BillSideReason::create(['stay_id' => $stay->id, 'print' => $row['print'], 'reason' => 'theirs', 'words' => 'Made-up example: nobody has a telephone at the bed any more', 'made_by' => $clerk->id]);
            }
        }

        foreach ([$night, $other] as $id) {
            BillName::create(['words' => mb_strtoupper((string) $names[$id]), 'item_id' => $id, 'made_by' => $clerk->id]);
        }

        // One repair waits already for a second person.
        PriceFix::create(['list_id' => $list->id, 'item_id' => $other, 'from_cents' => (int) $prices[$other], 'cents' => (int) $prices[$other] + 20_000, 'words' => 'Made-up example: agreement of this year, page 3', 'key' => (string) str()->uuid(), 'made_by' => $clerk->id]);
    }
}
