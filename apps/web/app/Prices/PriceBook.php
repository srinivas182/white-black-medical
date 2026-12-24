<?php

declare(strict_types=1);

namespace App\Prices;

use App\Activity\ActivityLog;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Refusal;
use Illuminate\Support\Carbon;

/** Changes services and prices of the current centre. Every change is in the log. */
final readonly class PriceBook
{
    /** Common services to start with, without prices: each centre decides its own. */
    private const array STARTER = [
        ['Doctor visit', 'visit', 15], ['Long doctor visit', 'visit', 30], ['Follow-up visit', 'visit', 10], ['Video visit', 'video', 15],
        ['Blood pressure check', 'test', 10], ['Blood sugar test', 'test', 10], ['Wound dressing', 'treatment', 20], ['Injection', 'treatment', 10], ['Medical report', 'paper', 20],
    ];

    public function __construct(private ActivityLog $log) {}

    /** @param  array{name: string, kind: string, minutes: int, vat_kind: string}  $data */
    public function add(array $data, StaffMember $by): Service
    {
        $this->nameIsFree($data['name'], null);
        $service = Service::create($data);
        $this->log->centre($by, 'price.service_added', ['service' => $service->name]);

        return $service;
    }

    /** Adds the common services that are not there yet. */
    public function addStarter(StaffMember $by): int
    {
        $known = Service::query()->pluck('name')->map(fn (string $name): string => mb_strtolower($name));
        $new = array_filter(self::STARTER, fn (array $s): bool => ! $known->contains(mb_strtolower($s[0])));

        foreach ($new as [$name, $kind, $minutes]) {
            Service::create(['name' => $name, 'kind' => $kind, 'minutes' => $minutes, 'vat_kind' => 'standard']);
        }

        if ($new !== []) {
            $this->log->centre($by, 'price.starter', ['count' => (string) count($new)]);
        }

        return count($new);
    }

    /** @param  array{name: string, kind: string, minutes: int, vat_kind: string}  $data */
    public function change(Service $service, array $data, StaffMember $by): void
    {
        $this->nameIsFree($data['name'], $service);
        $before = $service->name;
        $service->update($data);

        if ($service->wasChanged()) {
            $this->log->centre($by, 'price.service_changed', ['service' => $before, 'now' => $service->name]);
        }
    }

    public function offer(Service $service, bool $offered, StaffMember $by): void
    {
        $service->update(['offered' => $offered]);
        $this->log->centre($by, $offered ? 'price.service_returned' : 'price.service_stopped', ['service' => $service->name]);
    }

    /** Sets a price from a day on. With an empty amount a person goes back to the price of the centre. */
    public function set(Service $service, Payer $payer, ?int $cents, string $from, ?StaffMember $for, Country $country, StaffMember $by): void
    {
        $this->dayIsAllowed($from, $country);

        if ($cents === null && $for === null) {
            throw new Refusal('Type a price. To stop a service, use Stop offering.');
        }

        $before = PriceList::load()->on($from, $service->id, $payer, $for?->id);
        ServicePrice::query()->updateOrCreate(
            ['service_id' => $service->id, 'payer' => $payer, 'staff_member_id' => $for?->id, 'starts_on' => $from],
            ['amount_cents' => $cents],
        );
        $this->log->centre($by, 'price.set', array_filter([
            'service' => $service->name,
            'payer' => $payer->label(),
            'before' => $before === null ? null : Money::text($before, $country->sign),
            'now' => $cents === null ? 'the price of the centre' : Money::text($cents, $country->sign),
            'from' => Carbon::parse($from)->format('j M Y'),
            'person' => $for?->name,
        ], fn (?string $v): bool => $v !== null));
    }

    /**
     * What all centre prices would be after a raise. The same sum is used for the preview and for saving.
     *
     * @return list<array{service: string, name: string, payer: Payer, now: int, then: int}>
     */
    public function raisePlan(int $basisPoints, int $step, string $from): array
    {
        $list = PriceList::load();
        $plan = [];

        foreach (Service::query()->where('offered', true)->orderBy('name')->get() as $service) {
            foreach (Payer::cases() as $payer) {
                $now = $list->on($from, $service->id, $payer);

                if ($now === null) {
                    continue;
                }

                $then = Money::raise($now, $basisPoints, $step);

                if ($then !== $now) {
                    $plan[] = ['service' => $service->id, 'name' => $service->name, 'payer' => $payer, 'now' => $now, 'then' => $then];
                }
            }
        }

        return $plan;
    }

    public function raise(int $basisPoints, int $step, string $from, Country $country, StaffMember $by): int
    {
        $this->dayIsAllowed($from, $country);
        $plan = $this->raisePlan($basisPoints, $step, $from);

        // A price that is already planned for later would silently undo the raise.
        if (ServicePrice::query()->whereNull('staff_member_id')->where('starts_on', '>', $from)->exists()) {
            throw new Refusal('Some prices already change after this day. Choose a later day, or change those first.');
        }

        foreach ($plan as $line) {
            ServicePrice::query()->updateOrCreate(['service_id' => $line['service'], 'payer' => $line['payer'], 'staff_member_id' => null, 'starts_on' => $from], ['amount_cents' => $line['then']]);
        }

        if ($plan === []) {
            throw new Refusal('No price would change. Check the percentage and the rounding.');
        }

        $this->log->centre($by, 'price.raised', ['percent' => rtrim(rtrim(number_format($basisPoints / 100, 2, ',', ''), '0'), ','), 'count' => (string) count($plan), 'from' => Carbon::parse($from)->format('j M Y')]);

        return count($plan);
    }

    public function vat(bool $registered, ?string $number, Country $country, StaffMember $by): void
    {
        if ($registered && preg_match("/{$country->vatNumber}/", (string) $number) !== 1) {
            throw new Refusal($country->vatNumberHint);
        }

        $settings = VatSettings::current();
        $settings->fill(['registered' => $registered, 'number' => $registered ? $number : null])->save();
        $this->log->centre($by, 'price.vat', ['now' => $registered ? 'registered' : 'not registered']);
    }

    /** Prices of past days never change, because bills were made with them. */
    private function dayIsAllowed(string $from, Country $country): void
    {
        $today = $country->today();

        if ($from < $today->toDateString() || $from > $today->copy()->addYears(2)->toDateString()) {
            throw new Refusal('Choose today or a later day, at most two years ahead.');
        }
    }

    private function nameIsFree(string $name, ?Service $except): void
    {
        $taken = Service::query()->whereRaw('lower(name) = lower(?)', [$name])->when($except, fn ($q) => $q->whereKeyNot($except?->id))->exists();

        if ($taken) {
            throw new Refusal("You already have a service called {$name}.");
        }
    }
}
