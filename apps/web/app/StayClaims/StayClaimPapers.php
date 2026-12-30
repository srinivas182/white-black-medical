<?php

declare(strict_types=1);

namespace App\StayClaims;

use App\AfterHome\AfterRules;
use App\AfterHome\NextReport;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Claims\Claim;
use App\Country\Country;
use App\Refusal;
use App\Shelf\ShelfItem;
use App\Shelf\ShelfStock;
use App\StayFinal\StayFinal;
use App\Theatre\TheatreCase;
use App\Theatre\TheatreLine;
use App\Theatre\TheatreRules;
use App\TheatreStock\TheatreStockDesk;
use App\TheatreStock\TheatreStockRules;
use App\TheatreStock\TheatreUse;
use App\Wards\CaseDesk;
use App\Wards\Stay;

/** Papers of a stay for one claim, made from what is signed or written down already. Each one is a copy of the moment when it is released. */
final readonly class StayClaimPapers
{
    public function __construct(private StayClaimBook $book, private TheatreRules $theatre, private TheatreStockRules $stock, private AfterRules $after) {}

    /** @return array<string, mixed> The days, without the name of a ward: that can tell what illness it was */
    public function days(Claim $claim, Centre $centre): array
    {
        $country = Country::of($centre->country);
        $stay = $this->stay($claim);
        $given = $this->book->given($stay, $country);

        return ['stay' => ['number' => $stay->number, 'from' => $stay->in_at === null ? null : CaseDesk::day($stay->in_at, $country), 'until' => StayClaimBook::left($stay, $country), 'nights' => array_sum(CaseDesk::spent($stay, $country)['nights']), 'yes' => (string) $given['number'], 'yesUntil' => $given['until']]];
    }

    /** @return array<string, mixed> */
    public function make(string $kind, Claim $claim, string $source, Centre $centre): array
    {
        $stay = $this->stay($claim);

        return match ($kind) {
            'theatre' => $this->times($stay, $centre), 'implants' => $this->implants($stay), 'opnote' => $this->note($stay, $source), 'home' => $this->home($stay), default => throw new Refusal('This paper is ready already.'),
        };
    }

    /**
     * What is there before anybody asks. Never what stands in it.
     *
     * @return array<string, array{state: 'there'|'part'|'missing'|'none', have: int, all: int}>
     */
    public function there(Stay $stay): array
    {
        $cases = $this->book->operations($stay);
        $uses = $this->book->implants($cases);
        $batches = ShelfStock::query()->whereIn('id', $uses->pluck('stock_id')->unique())->pluck('batch', 'id');
        $count = fn (int $have, int $all): array => ['state' => $all === 0 ? 'none' : ($have === $all ? 'there' : ($have === 0 ? 'missing' : 'part')), 'have' => $have, 'all' => $all];
        $timed = count(array_filter($cases, fn (TheatreCase $c): bool => array_diff(['room', 'out'], array_keys(TheatreStockDesk::times($c->id))) === []));

        return [
            'stay' => ['state' => 'there', 'have' => 1, 'all' => 1],
            'theatre' => $count($timed, count($cases)),
            'implants' => $count($uses->filter(fn (TheatreUse $u): bool => (string) $batches->get($u->stock_id) !== '' || $u->serial !== '')->count(), $uses->count()),
            'opnote' => $count(count(array_filter($cases, fn (TheatreCase $c): bool => $c->closed_at !== null)), count($cases)),
            'home' => $this->report($stay) === null ? ['state' => 'missing', 'have' => 0, 'all' => 1] : ['state' => 'there', 'have' => 1, 'all' => 1],
        ];
    }

    /**
     * The papers as they would leave now, to be read before anybody releases them.
     *
     * @param  list<string>  $kinds
     * @return array<string, array{body: ?array<string, mixed>, why: string, seen: string}> By kind, and for a note by its operation
     */
    public function drafts(Claim $claim, array $kinds, Centre $centre): array
    {
        $found = [];

        foreach (array_intersect($kinds, ['theatre', 'implants', 'opnote', 'home']) as $kind) {
            foreach ($kind === 'opnote' ? array_column($this->notes($claim), 'id') : [''] as $source) {
                try {
                    $body = $this->make($kind, $claim, $source, $centre);
                    $found[$source === '' ? $kind : $source] = ['body' => $body, 'why' => '', 'seen' => self::mark($body)];
                } catch (Refusal $e) {
                    $found[$source === '' ? $kind : $source] = ['body' => null, 'why' => $e->getMessage(), 'seen' => ''];
                }
            }
        }

        return $found;
    }

    /** @param  array<string, mixed>  $body */
    public static function mark(array $body): string
    {
        return hash('sha256', (string) json_encode($body, JSON_UNESCAPED_UNICODE));
    }

    /** @return list<array{id: string, name: string, day: string}> Notes that are signed */
    public function notes(Claim $claim): array
    {
        return array_values(array_map(fn (TheatreCase $c): array => ['id' => $c->id, 'name' => $c->what, 'day' => $c->day], array_filter($this->book->operations($this->stay($claim)), fn (TheatreCase $c): bool => $c->closed_at !== null)));
    }

    private function report(Stay $stay): ?NextReport
    {
        return NextReport::query()->where('stay_id', $stay->id)->whereNotNull('signed_at')->whereNull('off_at')->orderByDesc('signed_at')->first();
    }

    /** @return array<string, mixed> */
    private function times(Stay $stay, Centre $centre): array
    {
        $zone = Country::of($centre->country)->timezone;
        $rows = [];

        foreach ($this->book->operations($stay) as $c) {
            $times = TheatreStockDesk::times($c->id);
            $rows[] = ['day' => $c->day, 'times' => array_map(fn (string $m): array => ['name' => $this->stock->moments[$m], 'at' => $times[$m]->copy()->setTimezone($zone)->format('H:i')], array_values(array_filter(array_keys($this->stock->moments), fn (string $m): bool => isset($times[$m]))))];
        }

        $rows !== [] || throw new Refusal('There was no operation in this stay.');

        return ['operations' => $rows];
    }

    /** @return array<string, mixed> */
    private function implants(Stay $stay): array
    {
        $cases = $this->book->operations($stay);
        $uses = $this->book->implants($cases);
        $uses->isNotEmpty() || throw new Refusal('Nothing is written down that stays in the body.');
        $items = ShelfItem::query()->whereIn('id', $uses->pluck('item_id')->unique())->get()->keyBy('id');
        $batches = ShelfStock::query()->whereIn('id', $uses->pluck('stock_id')->unique())->pluck('batch', 'id');

        return ['implants' => array_values($uses->map(fn (TheatreUse $u): array => ['day' => $u->day, 'name' => $items->firstOrFail('id', $u->item_id)->title(), 'amount' => $u->amount, 'unit' => $items->firstOrFail('id', $u->item_id)->unit, 'batch' => (string) $batches->get($u->stock_id), 'serial' => $u->serial, 'vendor' => (string) $u->brought])->all())];
    }

    /** @return array<string, mixed> */
    private function note(Stay $stay, string $source): array
    {
        $case = collect($this->book->operations($stay))->first(fn (TheatreCase $c): bool => $c->id === $source && $c->closed_at !== null) ?? throw new Refusal('Choose an operation with a signed note.');
        $lines = TheatreLine::query()->where('case_id', $case->id)->whereIn('kind', ['signed', 'added'])->orderBy('id')->get()->toBase();
        $signed = $lines->where('kind', 'signed')->last() ?? throw new Refusal('Choose an operation with a signed note.');
        $names = StaffMember::query()->pluck('name', 'id');
        $parts = [];

        foreach ($this->theatre->note as $key => $f) {
            $words = trim((string) ($signed->body['fields'][$key] ?? ''));
            $words === '' || $parts[] = ['title' => $f['title'], 'words' => $words];
        }

        // What was added below the signature belongs to the note.
        foreach ($lines->where('kind', 'added') as $l) {
            $parts[] = ['title' => 'Added later by '.$names->get($l->staff_id), 'words' => (string) ($l->body['words'] ?? '')];
        }

        return ['title' => $case->what, 'day' => $case->day, 'signer' => (string) $names->get($signed->staff_id), 'parts' => $parts];
    }

    /** @return array<string, mixed> */
    private function home(Stay $stay): array
    {
        $report = $this->report($stay) ?? throw new Refusal('There is no signed report for this stay.');
        $parts = [];

        foreach ($this->after->parts as $key => $title) {
            $words = trim($report->body['parts'][$key] ?? '');
            $words === '' || $parts[] = ['title' => $title, 'words' => $words];
        }

        return ['title' => 'Report after the stay', 'day' => (string) $report->signed_at?->toDateString(), 'signer' => (string) StaffMember::query()->find($report->signed_by)?->name, 'parts' => $parts];
    }

    private function stay(Claim $claim): Stay
    {
        return $this->book->stay($this->final($claim));
    }

    private function final(Claim $claim): StayFinal
    {
        return $this->book->final($claim) ?? throw new Refusal('This is not the claim of a stay.');
    }
}
