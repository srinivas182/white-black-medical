<?php

declare(strict_types=1);

namespace App\Claims;

use App\Bills\OpenBills;
use App\Centres\Centre;
use App\Country\Country;
use App\Proof\ClaimAppeal;
use Illuminate\Support\Carbon;

/**
 * Every day that somebody can miss: to send, to send corrected, to ask again, and until when the medical aid has to answer.
 *
 * @phpstan-type LastDay array{claimId: string, bill: int, patient: string, scheme: string, kind: string, day: string, days: int, cents: int}
 */
final readonly class LastDays
{
    public function __construct(private ClaimRules $rules) {}

    /** @return list<LastDay> The soonest first */
    public function rows(Centre $centre): array
    {
        $today = Carbon::parse(Country::of($centre->country)->today()->toDateString());
        $claims = Claim::query()->with('bill')->whereIn('state', ['open', 'ready', 'given'])->orderByRaw('coalesce(back_until, until)')->limit(2000)->get()->toBase();
        $answers = ClaimAnswer::query()->whereKey($claims->pluck('answer_id')->filter()->all())->get(['id', 'centre_id', 'until'])->keyBy('id');
        // Decided: nothing is open, or somebody has written down what the patient pays.
        $decided = OpenBills::query()->whereIn('b.id', $claims->where('state', 'given')->pluck('bill_id')->all())->where(fn ($q) => $q->whereRaw(OpenBills::OPEN.' <= 0')->orWhereExists(fn ($o) => $o->selectRaw('1')->from('own_parts as o')->whereColumn('o.bill_id', 'b.id')->whereNull('o.gone_at')))->pluck('b.id')->flip();
        // A letter is on its way: now it is their turn again.
        $letters = ClaimAppeal::query()->where('state', 'given')->pluck('given_on', 'claim_id');
        $patients = ClaimCheck::patients($claims);
        $rows = [];

        foreach ($claims as $c) {
            [$kind, $day] = match (true) {
                $c->state !== 'given' => [$c->back_until === null ? 'send' : 'fix', $c->back_until ?? $c->until],
                $decided->has($c->bill_id) => ['', null],
                $c->answer_id === null => ['wait', Carbon::parse($c->given['on'] ?? $c->day)->addDays($this->rules->answers['waitDays'])->toDateString()],
                $letters->has($c->id) => ['wait', Carbon::parse((string) $letters[$c->id])->addDays($this->rules->answers['waitDays'])->toDateString()],
                default => ['object', $answers->get($c->answer_id)?->until],
            };

            if ($day !== null) {
                $rows[] = ['claimId' => $c->id, 'bill' => $c->bill->number, 'patient' => $patients[$c->patient_id]->name(), 'scheme' => (string) ($c->bill->details['medicalAid']['scheme'] ?? ''), 'kind' => $kind, 'day' => $day, 'days' => (int) $today->diffInDays(Carbon::parse($day), false), 'cents' => $c->bill->total_cents];
            }
        }

        usort($rows, fn (array $a, array $b): int => [$a['day'], $a['bill']] <=> [$b['day'], $b['bill']]);

        return $rows;
    }
}
