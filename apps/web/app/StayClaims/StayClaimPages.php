<?php

declare(strict_types=1);

namespace App\StayClaims;

use App\Access\Ability;
use App\Activity\ActivityLog;
use App\Bills\Payment;
use App\Bills\PayWay;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Claims\Claim;
use App\Claims\ClaimAnswer;
use App\Claims\ClaimCheck;
use App\Country\Country;
use App\Patients\Deaths;
use App\Proof\ProofDesk;
use App\Shelf\ShelfItem;
use App\Shelf\ShelfStock;
use App\StayFinal\StayFinal;
use App\Theatre\TheatreCase;
use App\TheatreStock\TheatreUse;
use App\Wards\CaseDesk;
use App\Wards\Stay;
use App\Wards\StayItem;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Claims of stays in the shape that screens need. No code and no words of a note. */
final readonly class StayClaimPages
{
    private const int MOST = 200;

    private const int DAYS = 180;

    public function __construct(private StayClaimBook $book, private StayClaimPapers $papers, private ClaimCheck $check, private ProofDesk $proof, private ActivityLog $log) {}

    /** @return array<string, mixed> */
    public function board(Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $today = Carbon::parse($country->today()->toDateString());
        $claims = Claim::query()->with(['bill.lines', 'bill.payments'])->whereIn('bill_id', StayFinal::query()->whereNotNull('bill_id')->select('bill_id'))->whereNotIn('state', ['gone'])
            ->where(fn ($q) => $q->whereIn('state', ['open', 'ready', 'going'])->orWhere('day', '>=', $today->copy()->subDays(self::DAYS)->toDateString()))
            ->orderByRaw("case state when 'open' then 0 when 'ready' then 1 when 'going' then 2 else 3 end")->orderByRaw('coalesce(back_until, until)')->orderBy('id')->limit(self::MOST)->get()->toBase();
        $finals = $this->book->finals(array_values($claims->pluck('bill_id')->all()));
        $stays = Stay::query()->whereIn('id', $finals->pluck('stay_id'))->pluck('number', 'id');
        $patients = ClaimCheck::patients($claims);
        $problems = $this->check->of($claims->whereIn('state', ['open', 'ready'])->values(), $today->toDateString());
        $answers = ClaimAnswer::query()->whereIn('id', $claims->pluck('answer_id')->filter())->get()->keyBy('id');
        $names = StaffMember::query()->pluck('name', 'id');
        $sums = [];

        foreach ($claims as $c) {
            $answer = $answers->get((string) $c->answer_id);

            foreach ($answer === null || $answer->kind === 'needs' ? [] : $this->parts($c, $answer) as $p) {
                $sums[$p['part']] = ['asked' => ($sums[$p['part']]['asked'] ?? 0) + $p['asked'], 'paid' => ($sums[$p['part']]['paid'] ?? 0) + $p['paid']];
            }
        }

        $rows = array_values($claims->map(function (Claim $c) use ($finals, $stays, $patients, $problems, $answers, $names, $today): array {
            $found = array_values(array_unique(array_column($problems[$c->id] ?? [], 'key')));
            $final = $finals->firstOrFail('bill_id', $c->bill_id);

            return [
                'id' => $c->id, 'patient' => $patients[$c->patient_id]->name(), 'stay' => (int) $stays->get($final->stay_id), 'bill' => $c->bill->number, 'scheme' => (string) ($c->bill->details['medicalAid']['scheme'] ?? ''), 'day' => $c->day, 'cents' => $c->bill->total_cents, 'state' => $c->state,
                'doctor' => $c->person_id === null ? null : (string) $names->get($c->person_id), 'confirmed' => $c->confirmed_at !== null, 'problems' => $found, 'days' => (int) $today->diffInDays(Carbon::parse($c->back_until ?? $c->until), false),
                'answer' => $c->answer_kind, 'paid' => $this->paid($c), 'said' => $answers->get((string) $c->answer_id)?->cents,
            ];
        })->all());

        return ['rows' => $rows, 'parts' => array_map(fn (string $p): array => ['part' => $p, 'asked' => $sums[$p]['asked'] ?? 0, 'paid' => $sums[$p]['paid'] ?? 0], StayClaimBook::PARTS), 'may' => ['work' => $me->may(Ability::WorkClaims)], 'codes' => $this->withoutCode()];
    }

    /** @return array<string, mixed> One claim of a stay */
    public function file(string $id, Centre $centre, StaffMember $me): array
    {
        $claim = Claim::query()->with(['bill.lines', 'bill.payments'])->findOrFail($id);
        $final = $this->book->final($claim);
        abort_if($final === null, 404);
        $country = Country::of($centre->country);
        $stay = $this->book->stay($final);
        $patient = ClaimCheck::patients(collect([$claim]))[$claim->patient_id];
        $given = $this->book->given($stay, $country);
        $cases = $this->book->operations($stay);
        $today = $country->today()->toDateString();
        $answer = ClaimAnswer::query()->find($claim->answer_id);
        $problems = in_array($claim->state, ['open', 'ready'], true) ? $this->check->of(collect([$claim]), $today)[$claim->id] : [];
        $this->log->centre($me, 'stayclaim.read', ['person' => $patient->name()], patientId: $patient->id);

        return [
            'id' => $claim->id, 'bill' => $claim->bill->number, 'billStay' => $stay->id, 'state' => $claim->state, 'confirmed' => $claim->confirmed_at !== null, 'cents' => $claim->bill->total_cents, 'paid' => $this->paid($claim), 'scheme' => (string) ($claim->bill->details['medicalAid']['scheme'] ?? ''),
            'patient' => ['id' => $patient->id, 'name' => $patient->name(), 'number' => $patient->file_number, 'birthDate' => $patient->birth_date], 'died' => Deaths::has($patient->id), 'today' => $today, 'until' => $claim->back_until ?? $claim->until, 'days' => (int) Carbon::parse($today)->diffInDays(Carbon::parse($claim->back_until ?? $claim->until), false),
            'doctor' => $claim->person_id, 'doctors' => $this->doctors(array_column($cases, 'surgeon_id'), $claim->person_id), 'problems' => $problems,
            'time' => ['stay' => $stay->number, 'from' => $stay->in_at === null ? null : CaseDesk::day($stay->in_at, $country), 'left' => StayClaimBook::left($stay, $country), 'nights' => array_sum(CaseDesk::spent($stay, $country)['nights']), 'state' => $given['state'], 'until' => $given['until'], 'number' => (string) $given['number'], 'typed' => (string) ($claim->extra['auth'] ?? '')],
            'operations' => $this->operations($cases), 'papers' => $this->papers->there($stay), 'proof' => $claim->state === 'given' && $me->may(Ability::WorkClaims) && $this->proof->on($centre),
            'lines' => $this->lines($claim), 'answer' => $answer === null ? null : ['kind' => $answer->kind, 'day' => $answer->day, 'cents' => $answer->cents, 'words' => $answer->body['words'], 'parts' => $this->parts($claim, $answer), 'short' => $this->short($answer)],
            'may' => ['work' => $me->may(Ability::WorkClaims)],
        ];
    }

    /** @return array{items: list<array{id: string, name: string, unit: string, code: string}>} */
    public function codes(): array
    {
        $codes = StayCode::query()->pluck('code', 'item_id');

        return ['items' => array_values(StayItem::query()->where('active', true)->orderBy('name')->orderBy('id')->get()->map(fn (StayItem $i): array => ['id' => $i->id, 'name' => $i->name, 'unit' => $i->unit, 'code' => (string) $codes->get($i->id)])->all())];
    }

    private function withoutCode(): int
    {
        return StayItem::query()->where('active', true)->whereNotIn('id', StayCode::query()->where('code', '<>', '')->select('item_id'))->count();
    }

    /**
     * Who operated in this stay stands first.
     *
     * @param  list<string>  $surgeons
     * @return list<array{id: string, name: string, operated: bool}>
     */
    private function doctors(array $surgeons, ?string $now): array
    {
        return array_values(StaffMember::query()->get()->filter(fn (StaffMember $m): bool => $m->id === $now || StayClaimBook::answers($m))->map(fn (StaffMember $m): array => ['id' => $m->id, 'name' => $m->name, 'operated' => in_array($m->id, $surgeons, true)])->sortBy(fn (array $m): string => ($m['operated'] ? '0' : '1').mb_strtolower($m['name']))->all());
    }

    /**
     * @param  list<TheatreCase>  $cases
     * @return list<array<string, mixed>>
     */
    private function operations(array $cases): array
    {
        $uses = $this->book->implants($cases);
        $items = ShelfItem::query()->whereIn('id', $uses->pluck('item_id')->unique())->get()->keyBy('id');
        $batches = ShelfStock::query()->whereIn('id', $uses->pluck('stock_id')->unique())->pluck('batch', 'id');

        return array_map(fn (TheatreCase $c): array => ['id' => $c->id, 'day' => $c->day, 'signed' => $c->closed_at !== null, 'implants' => array_values($uses->where('case_id', $c->id)->map(fn (TheatreUse $u): array => ['id' => $u->id, 'name' => $items->firstOrFail('id', $u->item_id)->title(), 'amount' => $u->amount, 'unit' => $items->firstOrFail('id', $u->item_id)->unit, 'batch' => (string) $batches->get($u->stock_id), 'serial' => $u->serial, 'vendor' => $u->brought, 'settled' => $u->brought === null || $u->settled_at !== null])->all())], $cases);
    }

    /** @return list<array{part: string, name: string, count: int, cents: int}> */
    private function lines(Claim $claim): array
    {
        $parts = $this->book->parts($claim->bill->lines->toBase());

        return array_values($claim->bill->lines->toBase()->values()->map(fn ($l, int $i): array => ['part' => $parts[$i], 'name' => $l->name, 'count' => $l->quantity, 'cents' => $l->amount_cents])->all());
    }

    /** @return list<array{part: string, asked: int, paid: int}> Only parts that stand on the bill */
    private function parts(Claim $claim, ClaimAnswer $answer): array
    {
        $parts = $this->book->parts($claim->bill->lines->toBase());
        $sum = [];

        foreach ($answer->body['lines'] as $i => $l) {
            $p = $parts[$i] ?? 'other';
            $sum[$p] = ['part' => $p, 'asked' => ($sum[$p]['asked'] ?? 0) + $l['asked'], 'paid' => ($sum[$p]['paid'] ?? 0) + $l['cents']];
        }

        return array_values(array_filter(array_map(fn (string $p): ?array => $sum[$p] ?? null, StayClaimBook::PARTS)));
    }

    /** @return list<array{name: string, missing: int, words: string}> */
    private function short(ClaimAnswer $answer): array
    {
        $lines = array_filter($answer->body['lines'], fn (array $l): bool => $l['cents'] < $l['asked']);

        return array_values(array_map(fn (array $l): array => ['name' => $l['name'], 'missing' => $l['asked'] - $l['cents'], 'words' => $l['words']], $lines));
    }

    private function paid(Claim $claim): int
    {
        /** @var Collection<int, Payment> $all */
        $all = $claim->bill->payments->toBase();

        return (int) $all->filter(fn (Payment $p): bool => $p->way === PayWay::MedicalAid)->sum('amount_cents');
    }
}
