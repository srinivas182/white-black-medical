<?php

declare(strict_types=1);

namespace App\Demo;

use App\Agents\Agent;
use App\Agents\AgentCentre;
use App\Agents\AgentFees;
use App\Agents\AgentPaper;
use App\Agents\AgentPlan;
use App\Agents\Agents;
use App\Centres\Centre;
use App\Country\Country;
use App\Identity\Account;
use App\Identity\HqMember;
use App\Identity\Phone;
use App\Joining\JoinRequest;
use App\Packages\Invoice;
use App\Packages\InvoicePayment;
use App\Security\CentreKeys;
use App\Updates\Update;
use App\Updates\Updates;
use Illuminate\Support\Facades\DB;

/** A made-up agent with a made-up team. No percentage here is a proposal for a real plan. */
final readonly class DemoAgent
{
    /** Name, town, and which one brought this one: 0 is the agent who signs in. */
    private const array TEAM = [['Lerato Nkosi', 'Soweto', 0], ['Pieter Botha', 'Pretoria', 0], ['Ayesha Patel', 'Durban', 1], ['Sizwe Dube', 'Polokwane', 3]];

    /** Name, who brought it, days since it came, months paid, one more that is not paid. */
    private const array CENTRES = [['Acacia Practice', 0, 120, 3, true], ['Baobab Laboratory', 0, 60, 1, true], ['Protea Clinic', 1, 90, 2, false], ['Marula Hospital', 3, 70, 1, false]];

    /** Way, and how many people open it on a good day. */
    private const array WAYS = [['whatsapp', 9], ['status', 7], ['facebook', 5], ['link', 3], ['qr', 2], ['email', 1]];

    public function __construct(private Updates $updates, private CentreKeys $keys, private AgentFees $fees) {}

    public function fill(Phone $phone, string $mark, Country $country): Agent
    {
        DB::select("select pg_advisory_xact_lock(hashtext('demo:updates'))");
        Update::query()->updateOrCreate(['key' => Agents::UPDATE], ['state' => 'done', 'percent' => 100, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
        $this->updates->forget();
        $known = Agent::query()->firstWhere('account_id', Account::forPhone($phone)->id);

        if ($known !== null) {
            return $known;
        }

        $hq = array_map(fn (int $i): HqMember => HqMember::query()->firstOrCreate(['account_id' => Account::forPhone(Phone::from($country->test ? Phone::demo("999{$i}") : "080000999{$i}"))->id], ['name' => $i === 5 ? 'Made-up Seller' : 'Made-up Bookkeeper', 'role' => $i === 5 ? 'hq-sales' : 'hq-finance']), [5, 6]);
        $month = $country->today()->startOfMonth();
        AgentPlan::query()->whereNotNull('second_at')->exists() || (new AgentPlan)->forceFill(['from_month' => $month->copy()->subMonths(6)->toDateString(), 'percents' => [10, 4, 2, 1, 0.5], 'months' => 12, 'words' => 'Made up, only to show how it looks. Real percentages come from HQ.', 'made_id' => $hq[0]->id, 'made_by' => $hq[0]->name, 'second_id' => $hq[1]->id, 'second_by' => $hq[1]->name, 'second_at' => now()->subMonths(6)])->save();
        $bank = ['holder' => "T Maseko $mark", 'bank' => 'Made-up Bank', 'branch' => '000000', 'account' => '0000001234'];
        $agents = [$this->agent($phone, 'Thabiso Maseko', 'Johannesburg', $country, null, $bank)];

        foreach (self::TEAM as $i => [$name, $town, $by]) {
            $agents[] = $this->agent(Phone::madeUp(), $name, $town, $country, $agents[$by]->id, $i === 0 ? [...$bank, 'holder' => 'L Nkosi'] : null);
        }

        foreach (self::CENTRES as [$title, $by, $ago, $paid, $more]) {
            $centre = (new Centre)->forceFill(['name' => "{$title} ({$mark})", 'package' => 'centre', 'cell' => config()->string('platform.cell'), 'country' => $country->code, 'status' => 'active', 'locked_key' => $this->keys->newLockedKey()]);
            $centre->save();
            AgentCentre::create(['for_centre_id' => $centre->id, 'agent_id' => $agents[$by]->id, 'since' => now()->subDays($ago)]);

            for ($i = $paid + ($more ? 1 : 0); $i > 0; $i--) {
                $day = $month->copy()->subMonths($i - 1)->toDateString();
                $invoice = Invoice::create(['number' => (int) Invoice::query()->max('number') + 1, 'for_centre_id' => $centre->id, 'month' => $day, 'day' => $day, 'due_day' => $month->copy()->subMonths($i - 1)->addDays(14)->toDateString(), 'total_cents' => 230_000, 'vat_cents' => 30_000,
                    'details' => ['from' => ['name' => 'Made up', 'address' => '', 'vat' => null, 'bank' => 'Test bank'], 'to' => ['name' => $title, 'address' => null, 'vat' => null], 'lines' => [['title' => 'Package (demo)', 'units' => 1, 'unit' => 'centre', 'price' => 200_000, 'amount' => 200_000]], 'vatRate' => 15]]);
                $more && $i === 1 || InvoicePayment::create(['invoice_id' => $invoice->id, 'amount_cents' => 230_000, 'day' => $day, 'key' => (string) str()->uuid7(), 'written_by' => 'Made up']);
            }
        }

        $days = [];

        foreach (range(0, 29) as $back) {
            foreach (self::WAYS as $w => [$way, $good]) {
                $people = intdiv($good * (30 - $back) * (3 + ($back * 7 + $w * 5) % 5), 150);
                $people === 0 || $days[] = ['agent_id' => $agents[0]->id, 'day' => $country->today()->subDays($back)->toDateString(), 'way' => $way, 'post' => '', 'views' => $people + intdiv($people, 2), 'people' => $people, 'asked' => $back === 4 && $w === 0 ? 1 : 0];
            }
        }

        foreach (['doctors-01' => 21, 'centres-06' => 17, 'reception-02' => 12, 'nurses-03' => 9, 'laboratories-01' => 6, 'everybody-12' => 4] as $post => $people) {
            $days[] = ['agent_id' => $agents[0]->id, 'day' => $country->today()->subDays(3)->toDateString(), 'way' => 'whatsapp', 'post' => $post, 'views' => $people + 3, 'people' => $people, 'asked' => 0];
        }

        DB::table('agent_days')->insert($days);

        // One paper for what is older, so the page shows both.
        $old = array_values(array_filter($this->fees->open($agents[0])['ready'], fn (array $l): bool => $l['month'] < $month->toDateString()));
        $old === [] || (new AgentPaper)->forceFill(['agent_id' => $agents[0]->id, 'number' => 1, 'lines' => $old, 'total_cents' => array_sum(array_column($old, 'cents')), 'bank' => $bank, 'made_id' => $hq[1]->id, 'made_by' => $hq[1]->name, 'created_at' => $month->copy(), 'paid_on' => $country->today()->toDateString(), 'paid_id' => $hq[0]->id, 'paid_by' => $hq[0]->name])->save();
        $asks = Phone::madeUp();
        JoinRequest::create(['centre_name' => "Jacaranda Practice ({$mark})", 'town' => 'Midrand', 'package' => 'centre', 'contact_name' => 'Made up', 'phone' => (string) $asks, 'phone_index' => $asks->index(), 'agent_id' => $agents[0]->id]);

        return $agents[0];
    }

    /** @param  ?array{holder: string, bank: string, branch: string, account: string}  $bank */
    private function agent(Phone $phone, string $name, string $town, Country $country, ?string $by, ?array $bank): Agent
    {
        $a = (new Agent)->forceFill(['account_id' => Account::forPhone($phone)->id, 'name' => $name, 'phone' => (string) $phone, 'town' => $town, 'country' => $country->code, 'code' => strtoupper(substr(strtr(md5($name.$phone), '01', 'xy'), 0, 8)), 'parent_id' => $by, 'agreed_at' => now()->subDays(130), 'created_at' => now()->subDays(130), 'bank' => $bank, 'bank_at' => $bank === null ? null : now()->subDays(40)]);
        $a->save();

        return $a;
    }
}
