<?php

declare(strict_types=1);

namespace App\Repeats;

use App\Centres\Centre;
use App\Refusal;
use App\Tenancy\CentreContext;
use Closure;
use Illuminate\Http\Request;

/** Whoever brings a parcel opens it with the code on its outside. No patient, no medicine, not even that a doctor wrote it. */
final readonly class DropDoor
{
    public function __construct(private CentreContext $context, private RepeatRules $rules, private ParcelDesk $desk) {}

    public function open(Request $request, string $code): void
    {
        $found = ParcelDesk::find($code) ?? throw new Refusal('This code opens nothing. Look at the label on the outside.');
        $request->session()->put('drop', [...$found, 'until' => now()->addMinutes($this->rules->number('carryMinutes'))->getTimestamp()]);
    }

    /** @return ?array<string, mixed> Null: nothing is open */
    public function page(Request $request): ?array
    {
        return $this->inside($request, fn (Parcel $p): array => ['state' => $p->state, 'pharmacy' => $p->who['pharmacy'], 'phone' => $p->who['phone'], 'cold' => $p->cold, 'bringer' => $p->bringer['name'] ?? '', 'receiver' => $p->state === 'sent' ? $p->receiver : null, 'locked' => $p->code_tries >= $this->rules->number('codeTries')]);
    }

    public function hand(Request $request, bool $named, string $code): void
    {
        $late = new Refusal('The page was open for too long. Type the code of the label again.');
        // Two steps: a wrong try has to stay written.
        $looked = $this->inside($request, function (Parcel $p) use ($code): array {
            $p->state === 'sent' || throw new Refusal('This is not on the way any more.');

            return $this->desk->isRight($p->id, $code) ? ['ok' => true] : ['ok' => false, 'words' => $this->desk->wrongWords($p->id)];
        }) ?? throw $late;
        $looked['ok'] || throw new Refusal($looked['words']);
        $this->inside($request, function (Parcel $p, Centre $centre) use ($named): array {
            $this->desk->hand($p->id, $named, '', $p->bringer['name'] ?? '', $centre);

            return [];
        }) ?? throw $late;
    }

    public function miss(Request $request, string $why): void
    {
        $this->inside($request, function (Parcel $p, Centre $centre) use ($why): array {
            $this->desk->miss($p->id, $why, $centre);

            return [];
        }) ?? throw new Refusal('The page was open for too long. Type the code of the label again.');
    }

    /**
     * @param  Closure(Parcel, Centre): array<string, mixed>  $work
     * @return ?array<string, mixed>
     */
    private function inside(Request $request, Closure $work): ?array
    {
        $door = $request->session()->get('drop');
        $centre = ! is_array($door) || $door['until'] < now()->getTimestamp() ? null : Centre::query()->where('status', 'active')->find((string) $door['centre']);

        return $centre === null ? null : $this->context->run($centre->id, function () use ($door, $centre, $work): ?array {
            $parcel = Parcel::query()->find((string) $door['parcel']);

            return $parcel === null ? null : $work($parcel, $centre);
        });
    }
}
