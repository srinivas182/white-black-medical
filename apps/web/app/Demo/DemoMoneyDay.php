<?php

declare(strict_types=1);

namespace App\Demo;

use App\Bills\Bill;
use App\Bills\Payment;
use App\Bills\PayWay;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\MoneyDay\BillWait;
use App\MoneyDay\DaySums;
use App\MoneyDay\MoneyBegin;
use App\MoneyDay\MoneyClose;
use App\MoneyDay\MoneyDayDesk;
use App\MoneyDay\MoneyDayRules;
use App\MoneyDay\MoneyGate;
use App\MoneyDay\MoneyPlan;
use App\MoneyDay\MoneyRead;
use App\MoneyDay\MoneySign;
use App\MoneyDay\MoneyTick;
use App\StayFinal\FinalDesk;
use App\StayFinal\StayFinal;
use App\Updates\Update;
use App\Updates\Updates;
use App\Wards\Stay;
use Illuminate\Support\Facades\DB;

/** Some days with money of stays. Everything is invented: no real bill, no real bank. After DemoStayFinal. */
final readonly class DemoMoneyDay
{
    public function __construct(private Updates $updates, private MoneyDayDesk $desk, private DaySums $sums) {}

    public function fill(Centre $centre, StaffMember $owner, Country $country): void
    {
        DB::select("select pg_advisory_xact_lock(hashtext('demo:updates'))");
        $row = Update::query()->firstOrNew(['key' => MoneyDayRules::UPDATE], ['percent' => 0, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
        $row->state === 'done' || $row->fill(['state' => 'running', 'first' => [...$row->first, $centre->id]])->save();
        $this->updates->forget();
        $clerk = StaffMember::query()->where('status', 'active')->whereKeyNot($owner->id)->orderBy('id')->firstOrFail();
        $this->desk->plan(array_map(fn (string $w): array => ['key' => null, 'words' => $w], ['Made-up example: ten bills agree with the old system', 'Made-up example: the price lists have two names', 'Made-up example: the accountant has seen a bill']), 10, $owner);

        foreach (MoneyPlan::query()->sole()->lines as $l) {
            MoneyTick::create(['ready' => $l['key'], 'done' => true, 'made_by' => $owner->id]);
        }

        foreach ([[$owner, 'Made-up example: I compared ten bills line by line.'], [$clerk, 'Made-up example: I looked at the price lists with the accountant.']] as [$who, $words]) {
            MoneySign::create(['print' => MoneyGate::print(), 'words' => $words, 'name' => $who->name, 'made_by' => $who->id]);
        }

        $begin = new MoneyBegin(['print' => MoneyGate::print(), 'made_by' => $owner->id]);
        $begin->created_at = now()->subDays(12);
        $begin->save();
        $open = Stay::query()->where('state', 'gone')->where('way', '<>', 'mistake')->orderBy('ended_at')->orderBy('id')->get()->reject(fn (Stay $s): bool => FinalDesk::live(StayFinal::query()->where('stay_id', $s->id)->whereNull('off_at')->first()))->values();

        foreach ([['Made-up example: the ward still looks for the paper of the theatre', $clerk->id, null], ['Made-up example: the medical aid calls back', null, $country->today()->addDays(2)->toDateString()]] as $i => [$why, $who, $until]) {
            isset($open[$i]) && BillWait::create(['stay_id' => $open[$i]->id, 'why' => $why, 'who' => $who, 'until_on' => $until, 'made_by' => $owner->id]);
        }

        $bill = Bill::query()->whereIn('id', StayFinal::query()->whereNotNull('bill_id')->select('bill_id'))->orderBy('number')->first();

        foreach ([[6, PayWay::Card, 10_000], [5, PayWay::BankTransfer, 20_000], [3, PayWay::Card, 40_000], [2, PayWay::BankTransfer, -20_000], [1, PayWay::Card, -50_000]] as [$ago, $way, $cents]) {
            $day = $country->today()->subDays($ago)->toDateString();

            if ($bill !== null) {
                // Paid, and paid back some days later, so that the bill of the demo stays as it was.
                Payment::create(['bill_id' => $bill->id, 'number' => ((int) Payment::query()->max('number')) + 1, 'way' => $way, 'amount_cents' => $cents, 'day' => $day, 'received_by' => $owner->id, 'note' => 'Made-up example', 'key' => (string) str()->uuid()]);
            }

            $now = $this->sums->of($day, $country);

            if ($ago === 1 || in_array('drawers', $now['waits'], true)) {
                continue;
            }

            foreach ($now['waits'] as $of) {
                // One day has a slip of the card machine with another amount.
                MoneyRead::create(['day' => $day, 'way' => $of, 'cents' => $now['sums'][$of] + ($ago === 3 ? 5_000 : 0), 'made_by' => $clerk->id]);
            }

            $now = $this->sums->of($day, $country);
            MoneyClose::create(['day' => $day, 'print' => $now['print'], 'off_cents' => $now['off'], 'why' => $now['off'] === 0 ? null : 'Made-up example: one slip was typed twice, the bank gives it back', 'agrees' => $now['off'] === 0, 'made_by' => $clerk->id]);
        }
    }
}
