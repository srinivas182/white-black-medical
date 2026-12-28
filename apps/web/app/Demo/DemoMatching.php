<?php

declare(strict_types=1);

namespace App\Demo;

use App\Bills\Bill;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Claims\Claim;
use App\Country\Country;
use App\Files\Table;
use App\Finance\BankDesk;
use App\Finance\Months;
use App\Matching\LetGoDesk;
use App\Matching\PayPlan;
use App\Matching\PlanDesk;
use App\Matching\Remit;
use App\Matching\RemitDesk;
use App\Matching\RemitLine;
use App\Matching\Shapes;
use App\Patients\Patient;
use App\Updates\Update;
use App\Updates\Updates;

/**
 * Half a year of payments of made-up medical aids, with a made-up bank file, short payments and payment plans. Goes on top of DemoAnswers and DemoMoney.
 *
 * @phpstan-type Row array{number: string, member: string, name: string, day: string, asked: ?int, paid: int, why: string, real: int}
 */
final readonly class DemoMatching
{
    private const array SCHEMES = ['Demo Scheme Blue', 'Demo Scheme Green', 'Demo Scheme Red', 'Demo Scheme Gold', 'Demo Scheme White'];

    public function __construct(private Updates $updates, private DemoAnswers $claims, private RemitDesk $desk, private Shapes $shapes, private BankDesk $bank, private PlanDesk $plans, private LetGoDesk $letGo) {}

    public function fill(Centre $centre, StaffMember $owner, Country $country): void
    {
        foreach ([Months::UPDATE, RemitDesk::UPDATE] as $key) {
            $row = Update::query()->firstOrNew(['key' => $key], ['percent' => 0, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
            in_array($centre->id, $row->first, true) || $row->state === 'done' || $row->fill(['state' => 'running', 'first' => [...$row->first, $centre->id]])->save();
        }

        $this->updates->forget();
        $people = Patient::query()->orderBy('file_number')->get()->filter(fn (Patient $p): bool => in_array($p->medical_aid['scheme'] ?? '', self::SCHEMES, true) && ($p->medical_aid['member'] ?? '') !== '')->groupBy(fn (Patient $p): string => (string) ($p->medical_aid['scheme'] ?? ''));

        // The months before. Each payment has one claim that was paid short.
        foreach ([128, 104, 83, 61, 44, 27, 12] as $i => $ago) {
            $scheme = self::SCHEMES[$i % 5];
            $rows = $this->sent($scheme, $people->get($scheme)?->all() ?? [], 7, $ago + 8 + $i, $centre, $country, $owner);
            $rows = $this->change($rows, 2, fn (array $r): array => [...$r, 'paid' => intdiv($r['paid'] * 4, 5), 'why' => 'DEMO: We pay less for this service than you ask.']);
            // Now and then a number is typed wrongly, and a person has to look.
            $rows = $i % 3 === 1 ? $this->change($rows, 4, fn (array $r): array => [...$r, 'number' => "9{$r['number']}77"]) : $rows;
            DemoQuality::then($ago, function () use ($scheme, $rows, $i, $centre, $country, $owner): void {
                $this->remit($scheme, 'PAY '.(5100 + $i), $rows, $centre, $country, $owner);
                $this->bankFile([[$country->today()->toDateString(), mb_strtoupper($scheme).' PAY '.(5100 + $i), array_sum(array_column($rows, 'paid'))], ...($i === 3 ? [[$country->today()->toDateString(), 'INTEREST', 1_280]] : [])], $country, $owner);
                $this->desk->auto($centre, $owner);

                foreach (RemitLine::query()->where('state', 'open')->get() as $l) {
                    $this->desk->settle($l->remit_id, $l->id, $rows[4]['real'], $centre, $owner);
                }
            });
        }

        // Yesterday: nearly all by itself, one number that nobody knows, one claim paid short, and money taken back.
        $rows = $this->sent('Demo Scheme Blue', $people->get('Demo Scheme Blue')?->all() ?? [], 9, 15, $centre, $country, $owner);
        $back = Bill::query()->whereIn('id', RemitLine::query()->where('state', 'done')->where('cents', '>', 20_000)->whereIn('remit_id', Remit::query()->where('scheme', 'Demo Scheme Blue')->select('id'))->select('bill_id'))->orderBy('number')->firstOrFail();
        $rows = $this->change($rows, 1, fn (array $r): array => [...$r, 'paid' => intdiv($r['paid'] * 3, 4), 'why' => 'DEMO: The money of this year is used up.']);
        $rows = $this->change($rows, 3, fn (array $r): array => [...$r, 'number' => "88{$r['number']}1", 'member' => '']);
        $rows[] = ['number' => (string) $back->number, 'member' => (string) $back->details['medicalAid']['member'], 'name' => (string) $back->details['patient'], 'day' => Claim::query()->where('bill_id', $back->id)->sole()->day, 'asked' => null, 'paid' => -9_000, 'why' => 'DEMO: Paid too much before.', 'real' => $back->number];
        $waits = $this->sent('Demo Scheme Green', $people->get('Demo Scheme Green')?->all() ?? [], 5, 11, $centre, $country, $owner);
        DemoQuality::then(1, function () use ($rows, $waits, $centre, $country, $owner): void {
            $this->remit('Demo Scheme Blue', 'PAY 5190', $rows, $centre, $country, $owner);
            $this->remit('Demo Scheme Green', 'PAY 7702', $waits, $centre, $country, $owner);
            $day = $country->today()->toDateString();
            $this->bankFile([[$day, 'DEMO SCHEME BLUE PAY 5190', array_sum(array_column($rows, 'paid'))], [$day, 'CASH DEPOSIT BRANCH 114', 45_000]], $country, $owner);
            $this->desk->auto($centre, $owner);
        });

        $this->people($centre, $country, $owner);
    }

    /** Paying in parts: one that goes well, one that missed two days, and one that waits for a yes of the patient. */
    private function people(Centre $centre, Country $country, StaffMember $owner): void
    {
        $owing = Patient::query()->orderBy('file_number')->get()->filter(fn (Patient $p): bool => $this->plans->owed($p)->isNotEmpty())->values();
        $mine = $owing->first(fn (Patient $p): bool => $p->first_name === 'Nomvula' && $p->last_name === 'Khoza');
        $others = $owing->reject(fn (Patient $p): bool => $p->id === $mine?->id)->values();
        $day = fn (int $in): string => $country->today()->addDays($in)->toDateString();
        $make = fn (Patient $p, int $in, int $times, bool $paper): PayPlan => $this->plans->make($p->id, ['first' => $day($in), 'times' => $times, 'paper' => $paper, 'key' => (string) str()->uuid()], $centre, $owner);
        $mine === null || $make($mine, 9, 2, false);

        foreach ($others->take(2) as $i => $p) {
            $plan = $make($p, $i === 0 ? 5 : 1, 2, true);
            // Made a while ago, and one of the days has passed.
            $i === 1 && $plan->days()->orderBy('id')->limit(1)->get()->each(fn ($d) => $d->update(['due_on' => $day(-9)]));
        }

        $rest = Claim::query()->whereIn('bill_id', RemitLine::query()->where('state', 'done')->whereNotNull('asked')->whereColumn('asked', '>', 'cents')->select('bill_id'))->orderBy('created_at')->orderBy('id')->limit(1)->get();
        $rest->each(fn (Claim $c) => $this->letGo->ask($c->bill_id, 'A small rest, and the patient has moved away', $owner));
    }

    /**
     * @param  array<array-key, Patient>  $people
     * @return list<Row>
     */
    private function sent(string $scheme, array $people, int $many, int $ago, Centre $centre, Country $country, StaffMember $owner): array
    {
        $rows = [];
        $people = array_values($people);
        $day = $country->today()->subDays($ago)->toDateString();

        for ($i = 0; $i < $many; $i++) {
            $p = $people[$i % count($people)];
            $claim = $this->claims->claim($p, $i % 3 === 0 ? ['Doctor visit', 'Blood sugar test'] : [$i % 2 === 0 ? 'Doctor visit' : 'Follow-up visit'], $centre, $country, $owner);
            $claim->forceFill(['day' => $day, 'state' => 'given', 'given' => ['way' => 'site', 'on' => $day, 'reference' => 'WEB '.(3000 + $i), 'by' => $owner->name]])->save();
            $rows[] = ['number' => (string) $claim->bill->number, 'member' => (string) ($p->medical_aid['member'] ?? ''), 'name' => mb_strtoupper("{$p->last_name} ".$p->first_name[0]), 'day' => $day, 'asked' => $claim->bill->total_cents, 'paid' => $claim->bill->total_cents, 'why' => '', 'real' => $claim->bill->number];
        }

        return $rows;
    }

    /** @param  list<Row>  $rows */
    private function remit(string $scheme, string $reference, array $rows, Centre $centre, Country $country, StaffMember $owner): void
    {
        $day = $country->today()->toDateString();
        $lines = [['Payment reference', 'Payment date', 'Your reference', 'Member number', 'Patient name', 'Service date', 'Claimed', 'Paid', 'Reason'], ...array_map(fn (array $r): array => [$reference, $day, $r['number'], $r['member'], $r['name'], $r['day'], $r['asked'] === null ? '' : Table::money($r['asked']), Table::money($r['paid']), $r['why']], $rows)];
        $this->desk->read($this->csv($lines), $scheme, null, $this->shapes->known('remit', [], '', $owner), $centre, $owner);
    }

    /** @param  list<array{string, string, int}>  $lines */
    private function bankFile(array $lines, Country $country, StaffMember $owner): void
    {
        $this->bank->read($this->csv([['Account Number', '62000004417'], ['Date', 'Description', 'Amount'], ...array_map(fn (array $l): array => [$l[0], $l[1], Table::money($l[2])], $lines)]), false, $country, $owner);
    }

    /** @param  list<list<string>>  $rows */
    private function csv(array $rows): string
    {
        return implode("\n", array_map(fn (array $r): string => implode(',', array_map(Table::cell(...), $r)), $rows));
    }

    /**
     * @param  list<Row>  $rows
     * @param  callable(Row): Row  $how
     * @return list<Row>
     */
    private function change(array $rows, int $at, callable $how): array
    {
        return array_map(fn (array $r, int $i): array => $i === $at ? $how($r) : $r, $rows, array_keys($rows));
    }
}
