<?php

declare(strict_types=1);

namespace App\Demo;

use App\Bills\BillMaker;
use App\Bills\CashDesk;
use App\Bills\PayWay;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Claims\Claim;
use App\Claims\ClaimAnswer;
use App\Claims\ClaimAnswers;
use App\Claims\ClaimDesk;
use App\Claims\ClaimLink;
use App\Claims\ClaimRules;
use App\Claims\LinkJob;
use App\ClaimTrial\SideBySide;
use App\ClaimTrial\SwitchTrial;
use App\ClaimTrial\TrialRules;
use App\Connections\Catalogue;
use App\Country\Country;
use App\Identity\Phone;
use App\Patients\Patient;
use App\Patients\PatientBook;
use App\Patients\PatientDetails;
use App\Updates\Update;
use App\Updates\Updates;
use Illuminate\Support\Facades\DB;
use LogicException;

/** Three made-up medical aids from the bill to the bank, compared with another system. Goes on top of DemoAnswers. The other system is made up too. */
final readonly class DemoTrial
{
    private const array PEOPLE = [['Amahle', 'Zungu'], ['Bernard', 'Louw'], ['Chantal', 'Fortuin'], ['Daniel', 'Mokoena'], ['Esther', 'Naidu'], ['Frans', 'Viljoen']];

    public function __construct(private Updates $updates, private DemoAnswers $claims, private PatientBook $patients, private ClaimDesk $desk, private ClaimRules $rules, private ClaimLink $link, private ClaimAnswers $answers, private SideBySide $sides, private TrialRules $trial, private Catalogue $catalogue, private SwitchTrial $switch, private BillMaker $bills, private CashDesk $cash) {}

    public function fill(Centre $centre, StaffMember $owner, Country $country): void
    {
        DB::select("select pg_advisory_xact_lock(hashtext('demo:updates'))");
        $row = Update::query()->firstOrNew(['key' => SideBySide::UPDATE], ['percent' => 0, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
        $row->state === 'done' || $row->fill(['state' => 'running', 'first' => [...$row->first, $centre->id]])->save();
        $this->updates->forget();

        $people = [];

        foreach ($this->trial->aids as $n => ['scheme' => $scheme]) {
            $people = [];

            foreach ([0, 1] as $i) {
                [$first, $last] = self::PEOPLE[2 * $n + $i];
                $p = $this->patients->register(new PatientDetails($first, $last, (1960 + 7 * $n + $i).'-03-1'.$n, $i === 0 ? 'female' : 'male', 'none', null, Phone::demo('07'.$n.$i), 'medical_aid', ['scheme' => $scheme, 'plan' => '', 'member' => (string) (8_100_000 + 100 * $n + $i).'0', 'dependant' => '00'], null), [], 40, $owner);
                $this->desk->member($p, "{$last} ".$first[0]);
                $this->desk->agree($p, true, 'paper', $centre, $owner);
                $people[] = $p;
            }

            foreach (range(1, [26, 9, 6][$n]) as $i) {
                $this->one($people[$i % 2], $n, $i, $centre, $country, $owner);
            }
        }

        // One bill was cancelled after its claim had gone out.
        $gone = $this->send($people[0] ?? throw new LogicException('No made-up medical aid.'), ['Doctor visit'], $centre, $country, $owner);
        $this->bills->credit($gone->bill, 'Wrong person', $centre, $owner);
        $this->switch->run('test', 'Demo');
    }

    private function one(Patient $p, int $n, int $i, Centre $centre, Country $country, StaffMember $owner): void
    {
        $claim = $this->send($p, $i % 3 === 0 ? ['Doctor visit', 'Blood sugar test'] : ['Doctor visit'], $centre, $country, $owner);
        $total = $claim->bill->total_cents;
        $job = LinkJob::query()->where(['kind' => 'send', 'claim_id' => $claim->id])->sole();

        // The slow one says nothing at first.
        for ($try = 0; $try < 2 && ClaimAnswer::query()->where('claim_id', $claim->id)->doesntExist(); $try++) {
            $said = $this->catalogue->claims('test')->outcome(['word' => 'yes'], $job->id);
            $said === null || $this->answers->fromLink($claim->id, $said, "{$job->id}:{$said['number']}", $centre);
        }

        $answer = ClaimAnswer::query()->where('claim_id', $claim->id)->sole();
        // Once less came than they had said.
        $came = $n === 1 && $i === 4 ? $answer->cents - 1_250 : $answer->cents;

        // The newest ones still wait for the money.
        if ($i > 2) {
            $this->answers->book($claim->id, $answer->id, $came, $centre, $owner);
            $came < $total && $i % 2 === 1 && $this->cash->receive($claim->bill()->firstOrFail(), PayWay::Card, $total - $came, (string) str()->uuid(), $country, $owner);
        }

        // Four are left to compare, and three do not say the same.
        if ($n === 2 && $i > 4 || $n === 1 && $i > 7) {
            return;
        }

        [$kind, $cents, $reason, $words] = match ([$n, $i]) {
            [1, 3] => ['paid', $total, 'theirs', 'The old system forgot the lower price of this medical aid'],
            [2, 2] => ['wait', 0, 'later', 'The old system asks only once a day'],
            [2, 3] => ['less', $answer->cents - 1, 'open', 'One cent. We ask the medical aid'],
            default => [$answer->kind, $answer->cents, null, ''],
        };
        $this->sides->say($claim->id, $kind, $cents, $reason, $words, $centre, $owner);
    }

    /** @param  list<string>  $names */
    private function send(Patient $p, array $names, Centre $centre, Country $country, StaffMember $owner): Claim
    {
        $claim = $this->claims->claim($p, $names, $centre, $country, $owner);
        $this->desk->ready($claim->id, array_keys(array_filter($this->rules->problems, fn (array $x): bool => ! $x['stop'])), $centre, $owner);
        $this->link->send($claim->id, $centre, $owner);
        $job = LinkJob::query()->where(['kind' => 'send', 'claim_id' => $claim->id])->sole();
        $this->link->depart($job->id);
        $this->link->carry($job->id, $centre);

        return $claim->refresh()->load('bill');
    }
}
