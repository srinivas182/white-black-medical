<?php

declare(strict_types=1);

namespace App\Collecting;

use App\Booking\BookingSettings;
use App\Centres\Centre;
use App\Country\Country;
use App\Lab\LabBag;
use App\Lab\LabSample;
use App\Look\Looks;
use App\Refusal;
use App\Tenancy\CentreContext;
use Closure;
use Illuminate\Http\Request;

/** A courier without an account opens one bag with the code on its outside. No patient, no test, not even a birth date. */
final readonly class CarryDoor
{
    public function __construct(private CentreContext $context, private CollectRules $rules, private CarryDesk $desk) {}

    public function open(Request $request, string $code): void
    {
        $found = CarryDesk::find($code) ?? throw new Refusal('This code opens nothing. Look at the label on the outside of the bag.');
        $request->session()->put('carry', [...$found, 'until' => now()->addMinutes($this->rules->number('carryMinutes'))->getTimestamp()]);
    }

    /** @return ?array<string, mixed> Null: nothing is open */
    public function page(Request $request): ?array
    {
        return $this->inside($request, function (LabBag $bag, Centre $centre): array {
            $country = Country::of($centre->country);
            $at = fn ($t): string => $t->copy()->setTimezone($country->timezone)->format('Y-m-d H:i');
            $limit = KeepLimit::query()->where(['lab_id' => $bag->lab_id, 'keep' => $bag->keep])->first();
            $hands = BagHand::query()->where('bag_id', $bag->id)->orderBy('id')->get();

            return [
                'centre' => app(Looks::class)->of($centre)->name(), 'phone' => (string) BookingSettings::current()->phone, 'lab' => $bag->lab->name, 'labPhone' => $bag->lab->phone, 'keep' => $bag->keep, 'tubes' => LabSample::query()->where('bag_id', $bag->id)->count(),
                'expected' => $at($bag->expected_at), 'late' => $bag->here_at === null && $bag->expected_at->isPast(), 'low' => $limit?->low, 'high' => $limit?->high, 'there' => $hands->last()?->step === 'lab' || $bag->here_at !== null,
                'hands' => array_values($hands->map(fn (BagHand $h): array => ['id' => $h->id, 'step' => $h->step, 'giver' => $h->giver, 'taker' => $h->taker, 'degrees' => $h->degrees, 'warmth' => $h->warmth, 'at' => $at($h->created_at)])->all()), 'look' => app(Looks::class)->of($centre)->front(),
            ];
        });
    }

    /** @param  'carry'|'lab'  $step */
    public function hand(Request $request, string $step, string $taker, ?float $degrees, ?string $noTemp, string $key): void
    {
        $this->inside($request, function (LabBag $bag) use ($step, $taker, $degrees, $noTemp, $key): array {
            $this->desk->hand($bag->id, $step, '', $taker, $degrees, $noTemp, $key, null);

            return [];
        }) ?? throw new Refusal('The page was open for too long. Type the code again.');
    }

    /**
     * @param  Closure(LabBag, Centre): array<array-key, mixed>  $work
     * @return ?array<array-key, mixed>
     */
    private function inside(Request $request, Closure $work): ?array
    {
        $door = $request->session()->get('carry');
        $centre = ! is_array($door) || $door['until'] < now()->getTimestamp() ? null : Centre::query()->where('status', 'active')->find((string) $door['centre']);

        return $centre === null ? null : $this->context->run($centre->id, function () use ($door, $centre, $work): ?array {
            $bag = LabBag::query()->with('lab')->find((string) $door['bag']);

            // Also when the update was taken back: a bag can be on the road.
            return $bag === null ? null : $work($bag, $centre);
        });
    }
}
