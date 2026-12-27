<?php

declare(strict_types=1);

namespace App\Lab;

use App\Booking\BookingSettings;
use App\Centres\Centre;
use App\Collecting\BagHand;
use App\Collecting\CarryDesk;
use App\Country\Country;
use App\Look\Looks;
use App\Refusal;
use App\Tenancy\CentreContext;
use Closure;
use Illuminate\Http\Request;

/**
 * An outside laboratory without an account opens one bag with the code on its paper, for half an hour, and says what came.
 * It sees what stands on the tubes: name, birth date and time. Not the tests and not the reason, those are on the paper.
 */
final readonly class LabDoor
{
    public function __construct(private CentreContext $context, private LabRules $rules) {}

    public function open(Request $request, string $code): void
    {
        $found = LabCode::find($code) ?? throw new Refusal('This code opens nothing. Look at the paper in the bag. After two weeks a code ends.');
        $request->session()->put('lab', [...$found, 'until' => now()->addMinutes($this->rules->openMinutes)->getTimestamp()]);
    }

    /** @return ?array<string, mixed> Null: nothing is open */
    public function page(Request $request): ?array
    {
        return $this->inside($request, function (LabBag $bag, Centre $centre): array {
            $all = app(LabReport::class)->bag($bag, Country::of($centre->country));

            return [
                'bag' => ['lab' => $bag->lab->name, 'centre' => app(Looks::class)->of($centre)->name(), 'phone' => (string) BookingSettings::current()->phone, 'keep' => $bag->keep, 'carrier' => $bag->carrier, 'sent' => $all['sent'], 'warm' => $bag->carry !== null && ! BagHand::query()->where(['bag_id' => $bag->id, 'step' => 'lab'])->exists(),
                    'tubes' => array_map(fn (array $r): array => ['id' => $r['id'], 'code' => $r['code'], 'patient' => $r['patient'], 'born' => $r['born'], 'tube' => $r['tube'], 'taken' => $r['taken'], 'late' => $r['late'], 'state' => $r['state'], 'problem' => $r['problem']], $all['samples'])],
                'look' => app(Looks::class)->of($centre)->front(),
            ];
        });
    }

    public function answer(Request $request, string $sampleId, string $to, string $refusal, string $words, string $who): void
    {
        $this->inside($request, function (LabBag $bag) use ($sampleId, $to, $refusal, $words, $who): array {
            $sample = LabSample::query()->where('bag_id', $bag->id)->findOrFail($sampleId);
            app(LabBook::class)->answer($sample, $to, $refusal, $words, "{$bag->lab->name}: {$who}");

            return [];
        }) ?? throw new Refusal('The page was open for too long. Type the code again.');
    }

    public function warm(Request $request, string $who, ?float $degrees, ?string $noTemp, string $key): void
    {
        $this->inside($request, function (LabBag $bag) use ($who, $degrees, $noTemp, $key): array {
            app(CarryDesk::class)->hand($bag->id, 'lab', '', "{$bag->lab->name}: {$who}", $degrees, $noTemp, $key, null);

            return [];
        }) ?? throw new Refusal('The page was open for too long. Type the code again.');
    }

    public function all(Request $request, int $counted, string $who): void
    {
        $this->inside($request, function (LabBag $bag) use ($counted, $who): array {
            app(LabBook::class)->allHere($bag, $counted, "{$bag->lab->name}: {$who}");

            return [];
        }) ?? throw new Refusal('The page was open for too long. Type the code again.');
    }

    /**
     * @param  Closure(LabBag, Centre): array<array-key, mixed>  $work
     * @return ?array<array-key, mixed>
     */
    private function inside(Request $request, Closure $work): ?array
    {
        $door = $request->session()->get('lab');
        $centre = ! is_array($door) || $door['until'] < now()->getTimestamp() ? null : Centre::query()->where('status', 'active')->find((string) $door['centre']);

        return $centre === null ? null : $this->context->run($centre->id, function () use ($door, $centre, $work): ?array {
            $bag = LabBag::query()->with('lab')->find((string) $door['bag']);

            return $bag === null ? null : $work($bag, $centre);
        });
    }
}
