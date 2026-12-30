<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\Centres\StaffMember;
use App\Country\Country;
use App\LocalMoney\LocalMoneyPages;
use App\LocalMoney\WayDesk;
use App\Prices\Money;
use App\Prices\Payer;
use App\Prices\PriceBook;
use App\Prices\PriceList;
use App\Prices\Service;
use App\Prices\ServicePrice;
use App\Prices\VatSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/** Everyone in the centre sees the prices. Only the owner and the practice manager change them. */
final class PricesController extends CentreController
{
    public function index(Request $request, PriceBook $book): Response
    {
        $country = $this->country($request);
        $today = $country->today()->toDateString();
        $list = PriceList::load();
        $vat = VatSettings::current();
        $rate = $country->vatRateOn($today);
        $mayChange = $this->me($request)->may(Ability::ManagePrices);
        $people = $this->peopleWithOwnPrice($request);

        return Inertia::render('centre/Prices', [
            ...$this->frame($request),
            'today' => $today, 'nextTax' => $vat->registered && app(WayDesk::class)->on($this->centre($request)) ? LocalMoneyPages::next($country) : null,
            'mayChange' => $mayChange,
            'vat' => ['registered' => $vat->registered, 'number' => $mayChange ? $vat->number : null, 'rate' => $rate / 100, 'hint' => $country->vatNumberHint],
            'people' => array_map(fn (string $id, string $name): array => ['id' => $id, 'name' => $name], array_keys($people), $people),
            'services' => Service::query()->orderByDesc('offered')->orderBy('name')->get()->map(fn (Service $s): array => [
                'id' => $s->id, 'name' => $s->name, 'kind' => $s->kind, 'minutes' => $s->minutes, 'vatKind' => $s->vat_kind, 'offered' => $s->offered,
                'prices' => collect(Payer::cases())->mapWithKeys(fn (Payer $p): array => [$p->value => $this->price($list, $today, $s, $p, $vat->rateFor($s, $rate))])->all(),
                'history' => $list->history($s->id)->map(fn (ServicePrice $p): array => [
                    'payer' => $p->payer->value, 'cents' => $p->amount_cents, 'from' => $p->starts_on, 'person' => $p->staff_member_id === null ? null : ($people[$p->staff_member_id] ?? 'Former colleague'),
                ])->all(),
            ])->all(),
            // Asked for only while somebody fills in the raise form.
            'plan' => Inertia::optional(fn (): array => $this->plan($request, $book)),
        ]);
    }

    public function store(Request $request, PriceBook $book): RedirectResponse
    {
        $this->allow($request, Ability::ManagePrices);
        $service = $book->add($this->serviceData($request), $this->me($request));

        return to_route('centre.prices', ['open' => $service->id])->with('message', $this->done("{$service->name} is added", 'Now set its price.'));
    }

    public function starter(Request $request, PriceBook $book): RedirectResponse
    {
        $this->allow($request, Ability::ManagePrices);
        $count = $book->addStarter($this->me($request));

        return to_route('centre.prices')->with('message', $this->done("{$count} services are added", 'Set your own price for each one. Stop what you do not offer.'));
    }

    public function update(Request $request, string $service, PriceBook $book): RedirectResponse
    {
        $this->allow($request, Ability::ManagePrices);
        $found = Service::query()->findOrFail($service);
        $book->change($found, $this->serviceData($request), $this->me($request));

        return to_route('centre.prices')->with('message', $this->done("{$found->name} is saved", 'Prices stay as they were.'));
    }

    public function offer(Request $request, string $service, PriceBook $book): RedirectResponse
    {
        $this->allow($request, Ability::ManagePrices);
        $offered = (bool) $request->validate(['offered' => ['required', 'boolean']])['offered'];
        $found = Service::query()->findOrFail($service);
        $book->offer($found, $offered, $this->me($request));

        return to_route('centre.prices')->with('message', $offered
            ? $this->done("{$found->name} is offered again", 'It has the same prices as before.')
            : $this->done("{$found->name} is stopped", 'Nobody can book it now. Old prices stay in the history.'));
    }

    /** @return array{now: ?int, vat: ?int, next: ?array{cents: ?int, from: string}} */
    private function price(PriceList $list, string $today, Service $service, Payer $payer, int $rate): array
    {
        $now = $list->on($today, $service->id, $payer);
        $next = $list->next($today, $service->id, $payer);

        return ['now' => $now, 'vat' => $now === null ? null : Money::vatInside($now, $rate), 'next' => $next === null ? null : ['cents' => $next->amount_cents, 'from' => $next->starts_on]];
    }

    public function set(Request $request, string $service, PriceBook $book): RedirectResponse
    {
        $this->allow($request, Ability::ManagePrices);
        $people = $this->peopleWithOwnPrice($request);
        $data = $request->validate([
            'payer' => ['required', Rule::enum(Payer::class)],
            'amount' => ['nullable', 'string', 'max:20'],
            'from' => ['required', 'date_format:Y-m-d'],
            'person' => ['nullable', Rule::in(array_keys($people))],
        ], ['payer.*' => 'Choose who pays.', 'from.*' => 'Choose the first day of this price.', 'person.*' => 'Choose a person of the care team.']);
        $found = Service::query()->findOrFail($service);

        try {
            $cents = ($data['amount'] ?? '') === '' ? null : Money::parse($data['amount']);
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['amount' => $e->getMessage()]);
        }

        $person = isset($data['person']) ? StaffMember::query()->whereKey($data['person'])->firstOrFail() : null;
        $book->set($found, Payer::from($data['payer']), $cents, $data['from'], $person, $this->country($request), $this->me($request));

        return to_route('centre.prices', ['open' => $found->id])->with('message', $this->done('The price is saved', 'Bills of earlier days keep the old price.'));
    }

    public function raise(Request $request, PriceBook $book): RedirectResponse
    {
        $this->allow($request, Ability::ManagePrices);
        [$percent, $step, $from] = $this->raiseData($request);
        $count = $book->raise($percent, $step, $from, $this->country($request), $this->me($request));

        return to_route('centre.prices')->with('message', $this->done("{$count} prices are raised", 'They start on the day you chose. Own prices of doctors did not change.'));
    }

    public function vat(Request $request, PriceBook $book): RedirectResponse
    {
        $this->allow($request, Ability::ManagePrices);
        $data = $request->validate(['registered' => ['required', 'boolean'], 'number' => ['nullable', 'string', 'max:30']]);
        $number = preg_replace('/\s/', '', (string) ($data['number'] ?? ''));
        $book->vat((bool) $data['registered'], $number, $this->country($request), $this->me($request));

        return to_route('centre.prices')->with('message', $this->done('VAT is saved', $data['registered'] ? 'Prices now show the VAT inside.' : 'Prices show no VAT.'));
    }

    /** @return array{name: string, kind: string, minutes: int, vat_kind: string} */
    private function serviceData(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'kind' => ['required', Rule::in(Service::KINDS)],
            'minutes' => ['required', 'integer', 'min:5', 'max:480'],
            'vat_kind' => ['required', Rule::in(Service::VAT_KINDS)],
        ], ['name.*' => 'Type the name of the service.', 'kind.*' => 'Choose what it is.', 'minutes.*' => 'Type the minutes, from 5 to 480.', 'vat_kind.*' => 'Choose the VAT.']);

        return ['name' => trim($data['name']), 'kind' => $data['kind'], 'minutes' => (int) $data['minutes'], 'vat_kind' => $data['vat_kind']];
    }

    /** @return array{int, int, string} */
    private function raiseData(Request $request): array
    {
        $request->merge(['percent' => str_replace(',', '.', $request->string('percent')->toString())]);
        $data = $request->validate([
            'percent' => ['required', 'numeric', 'decimal:0,2', 'min:-50', 'max:50'],
            'step' => ['required', Rule::in(['100', '500', '1000'])],
            'from' => ['required', 'date_format:Y-m-d'],
        ], ['percent.*' => 'Type a percentage from -50 to 50, for example 6,5.', 'step.*' => 'Choose the rounding.', 'from.*' => 'Choose the first day.']);

        return [(int) round((float) $data['percent'] * 100), (int) $data['step'], $data['from']];
    }

    /** @return list<array{name: string, payer: string, now: int, then: int}> */
    private function plan(Request $request, PriceBook $book): array
    {
        $this->allow($request, Ability::ManagePrices);
        [$percent, $step, $from] = $this->raiseData($request);

        return array_map(fn (array $l): array => ['name' => $l['name'], 'payer' => $l['payer']->value, 'now' => $l['now'], 'then' => $l['then']], $book->raisePlan($percent, $step, $from));
    }

    /**
     * People of the care team can have their own price.
     *
     * @return array<string, string>
     */
    private function peopleWithOwnPrice(Request $request): array
    {
        $care = $this->roles->roleKeysIn('care-team');

        return StaffMember::query()->where('status', '<>', 'stopped')->get()
            ->filter(fn (StaffMember $m): bool => array_intersect($m->roles, $care) !== [])
            ->mapWithKeys(fn (StaffMember $m): array => [$m->id => $m->name])->sort()->all();
    }

    private function country(Request $request): Country
    {
        return Country::of($this->centre($request)->country);
    }
}
