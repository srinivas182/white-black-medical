<?php

declare(strict_types=1);

namespace App\Demo;

use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Claims\Claim;
use App\Claims\ClaimAnswer;
use App\Claims\ClaimNumbers;
use App\Country\Country;
use App\Notes\Note;
use App\Patients\Patient;
use App\Proof\AppealDesk;
use App\Proof\ClaimAppeal;
use App\Proof\ClaimAsk;
use App\Proof\ClaimProof;
use App\Proof\ClaimQuestion;
use App\Proof\DoorDesk;
use App\Proof\ProofDesk;
use App\Updates\Update;
use App\Updates\Updates;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** A medical aid asks for more, letters that ask again, and the months before. Goes on top of DemoAnswers and DemoMoney. Everything is made up. */
final readonly class DemoProof
{
    public function __construct(private Updates $updates, private ProofDesk $desk, private DoorDesk $doors, private ClaimNumbers $numbers) {}

    public function fill(Centre $centre, StaffMember $owner, Country $country): void
    {
        DB::select("select pg_advisory_xact_lock(hashtext('demo:updates'))");
        $row = Update::query()->firstOrNew(['key' => ProofDesk::UPDATE], ['percent' => 0, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
        $row->state === 'done' || $row->fill(['state' => 'running', 'first' => [...$row->first, $centre->id]])->save();
        $this->updates->forget();
        $typed = $this->numbers->typed();
        $typed['people'][$owner->id] = ['practice' => $typed['people'][$owner->id]['practice'] ?? 'DEMO 01', 'registration' => 'DEMO MP 01'];
        $this->numbers->save($typed);
        $today = $country->today();
        $on = fn (int $days): string => $today->copy()->subDays($days)->toDateString();

        // Of the family: a report is asked for. Nobody has written it yet.
        $child = Patient::query()->get()->firstOrFail(fn (Patient $p): bool => $p->first_name === 'Thabiso');
        $claim = Claim::query()->with(['bill.payments', 'bill.creditNote'])->where(['patient_id' => $child->id, 'state' => 'given'])->oldest()->oldest('id')->get()->firstOrFail(fn (Claim $c): bool => $c->bill->open() > 0);
        Note::create(['patient_id' => $child->id, 'written_by' => $owner->id, 'body' => ['reason' => 'Looked at again', 'think' => 'Better. Dry cough at night only'], 'closed' => false, 'about_day' => $claim->day, 'key' => (string) str()->uuid()]);
        $this->desk->ask($claim->id, ['day' => $on(0), 'until' => $today->copy()->addDays(9)->toDateString(), 'words' => 'DEMO: Why was a second visit needed in the same week?', 'kinds' => ['claim', 'report']], $centre, $owner);

        // Somebody can look since three days, and asks something.
        $other = Claim::query()->where('state', 'given')->whereNot('patient_id', $child->id)->whereNull('answer_id')->oldest()->oldest('id')->firstOrFail();
        $this->desk->ask($other->id, ['day' => $on(4), 'until' => $on(-3), 'words' => 'DEMO: Please send the claim and the bill again.', 'kinds' => ['claim', 'bill']], $centre, $owner);
        $this->doors->open($other->id, ['name' => 'Lindiwe Demo', 'company' => 'Demo Scheme Blue', 'days' => 14], $centre, $owner);
        $door = DB::table('claim_doors')->where('claim_id', $other->id)->value('id');

        foreach (['opened', 'claim', 'opened', 'bill'] as $i => $what) {
            DB::table('claim_looks')->insert(['centre_id' => $centre->id, 'door_id' => $door, 'what' => $what, 'created_at' => now()->subHours(30 - 7 * $i)]);
        }

        ClaimQuestion::create(['door_id' => $door, 'key' => (string) str()->uuid(), 'words' => 'DEMO: Is the bill of the same day as the visit?']);

        // Pays nothing, and said so much too late: a letter can say that.
        $no = Claim::query()->with(['bill.payments', 'bill.creditNote'])->where(['state' => 'given', 'answer_kind' => 'none'])->get()->firstOrFail(fn (Claim $c): bool => $c->bill->open() > 0);
        $answer = ClaimAnswer::query()->findOrFail($no->answer_id);
        $answer->update(['confirmed_by' => $owner->id, 'confirmed_at' => now()]);
        $no->update(['given' => [...($no->given ?? []), 'on' => Carbon::parse($answer->day)->subDays(41)->toDateString()]]);

        $this->past($owner, $today, $no->id);
    }

    /** What happened in the months before: papers in time and too late, letters won and lost. */
    private function past(StaffMember $owner, Carbon $today, string $except): void
    {
        $answers = ClaimAnswer::query()->whereNot('claim_id', $except)->whereIn('kind', ['less', 'none'])->whereNotNull('confirmed_at')->where('day', '<', $today->copy()->subDays(7)->toDateString())->orderBy('day')->orderBy('id')->limit(24)->get();

        foreach ($answers as $i => $a) {
            $claim = Claim::query()->with('bill')->findOrFail($a->claim_id);
            $given = Carbon::parse($a->day)->addDays(2 + $i % 5);
            $ask = ClaimAsk::create(['claim_id' => $claim->id, 'day' => $a->day, 'until' => $given->copy()->addDays($i % 5 === 3 ? -1 : 4)->toDateString(), 'words' => 'DEMO: Please send the claim again.', 'state' => 'given', 'given_way' => $i % 3 === 0 ? 'paper' : 'page', 'given_on' => $given->toDateString(), 'given_by' => $owner->id, 'made_by' => $owner->id]);
            ClaimProof::create(['ask_id' => $ask->id, 'kind' => 'claim', 'state' => 'ready', 'body' => ['packet' => $claim->packet ?? ['codes' => ['QX1.0'], 'lines' => [], 'total' => $claim->bill->total_cents, 'person' => ['name' => $owner->name, 'practice' => ''], 'centre' => ['practice' => ''], 'auth' => '']], 'done_by' => $owner->id, 'done_at' => $given]);

            if ($i % 2 === 1) {
                continue;
            }

            $short = $claim->bill->total_cents - $a->cents;
            $won = [$short, 0, intdiv($short, 2), $short][intdiv($i, 2) % 4];
            ClaimAppeal::create(['claim_id' => $claim->id, 'answer_id' => $a->id, 'step' => 1, 'state' => $won === 0 ? 'lost' : ($won === $short ? 'won' : 'part'), 'cents' => $short, 'made_by' => $owner->id, 'signed_by' => $owner->id, 'signed_at' => $given, 'given_way' => 'paper', 'given_on' => $given->toDateString(), 'result_on' => $given->copy()->addDays(4)->toDateString(), 'won_cents' => $won,
                'body' => ['to' => $scheme = (string) ($claim->bill->details['medicalAid']['scheme'] ?? ''), 'scheme' => $scheme, 'reason' => app(AppealDesk::class)->reason($a), 'parts' => [], 'own' => '', 'head' => ['centre' => '', 'address' => '', 'practice' => '', 'patient' => (string) $claim->bill->details['patient'], 'member' => '', 'dependant' => '', 'bill' => $claim->bill->number, 'day' => $claim->day, 'total' => $claim->bill->total_cents, 'answered' => $a->day, 'reference' => '', 'lines' => []], 'signer' => $owner->name]]);
        }
    }
}
