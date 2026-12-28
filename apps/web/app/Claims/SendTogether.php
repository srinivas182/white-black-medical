<?php

declare(strict_types=1);

namespace App\Claims;

use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Refusal;
use Illuminate\Support\Facades\DB;

/** Many finished claims with one tap. Each one is checked once more: a day can change what was right when it was finished. */
final readonly class SendTogether
{
    public function __construct(private ClaimLink $link, private ClaimCheck $check, private ClaimRules $rules) {}

    /**
     * @param  list<string>  $ids
     * @return array{sent: int, number: ?int, left: list<array{id: string, bill: int, why: string}>}
     */
    public function send(array $ids, Centre $centre, StaffMember $me): array
    {
        $this->link->begins($centre) || throw new Refusal('The link to the medical aids is not connected, or HQ has not opened your centre for real claims yet. Look on the page of the link.');

        return DB::transaction(function () use ($ids, $centre, $me): array {
            $claims = Claim::query()->with(['bill.lines', 'bill.payments'])->whereKey($ids)->orderBy('id')->lockForUpdate()->get()->toBase();
            $problems = $this->check->of($claims->where('state', 'ready')->values(), Country::of($centre->country)->today()->toDateString());
            $batch = (string) str()->uuid();
            [$sent, $cents, $left] = [0, 0, []];

            foreach ($claims as $claim) {
                $why = $claim->state === 'ready' ? $this->why($claim, array_column($problems[$claim->id] ?? [], 'key')) : 'It was not waiting to be sent any more';

                if ($why !== null) {
                    $left[] = ['id' => $claim->id, 'bill' => $claim->bill->number, 'why' => $why];

                    continue;
                }

                $this->link->send($claim->id, $centre, $me, $batch);
                $sent++;
                $cents += $claim->bill->total_cents;
            }

            if ($sent === 0) {
                return ['sent' => 0, 'number' => null, 'left' => $left];
            }

            DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', ["claim-batches:{$centre->id}"]);
            $made = ClaimBatch::create(['id' => $batch, 'number' => (int) ClaimBatch::query()->max('number') + 1, 'many' => $sent, 'cents' => $cents, 'made_by' => $me->id]);

            return ['sent' => $sent, 'number' => $made->number, 'left' => $left];
        });
    }

    /**
     * What came up after somebody had finished it.
     *
     * @param  list<string>  $keys
     */
    public function why(Claim $claim, array $keys): ?string
    {
        foreach ($keys as $key) {
            if ($this->rules->problems[$key]['stop'] || ! in_array($key, $claim->looked, true)) {
                return $this->rules->problems[$key]['title'];
            }
        }

        return null;
    }
}
