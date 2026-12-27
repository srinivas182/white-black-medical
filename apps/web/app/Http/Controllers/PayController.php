<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Bills\Bill;
use App\Centres\Centre;
use App\Connections\SendFailed;
use App\Country\Country;
use App\Look\Looks;
use App\Online\OnlineDesk;
use App\Online\PayLinks;
use App\OwnPart\OwnMoney;
use App\Tenancy\CentreContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/** The page behind a link to pay. Whoever has the link sees the name of the centre and the amount, nothing about the patient. */
final class PayController extends Controller
{
    public function show(Request $request, string $word, CentreContext $context): Response
    {
        $page = $this->within($context, $word, function (Centre $centre, Bill $bill) use ($word): array {
            $online = app(OnlineDesk::class);
            $country = Country::of($centre->country);
            $waits = false;

            foreach ($online->watched($bill) as $try) {
                // Not at each refresh: the service limits how often we may ask.
                if (RateLimiter::attempt("pay-look:{$try->id}", 1, fn (): bool => true, 4)) {
                    try {
                        $try = $online->look($try, $country);
                    } catch (SendFailed) {
                    }
                }

                $waits = $waits || $try->state === 'open';
            }

            $bill->load(['payments', 'creditNote']);
            $look = app(Looks::class)->of($centre);

            return [
                'centre' => $look->name(), 'registered' => $look->name() === $centre->name ? null : $centre->name, 'look' => $look->front(), 'number' => $bill->number, 'total' => $bill->total_cents, 'open' => $due = app(OwnMoney::class)->due($bill), 'part' => $due > 0 && $due < $bill->open(), 'later' => $due === 0 && $bill->open() > 0, 'cancelled' => $bill->creditNote !== null,
                'possible' => app(PayLinks::class)->possible($bill), 'waits' => $waits, 'practice' => $online->isPractice(), 'word' => $word,
            ];
        });

        $answer = Inertia::render('Pay', $page === null ? ['bill' => null] : ['bill' => $page, 'back' => $request->has('back')])->toResponse($request);
        $answer->headers->set('X-Robots-Tag', 'noindex');
        $answer->headers->set('Referrer-Policy', 'no-referrer');

        return $page === null ? $answer->setStatusCode(404) : $answer;
    }

    public function start(string $word, CentreContext $context): Response
    {
        $address = $this->within($context, $word, fn (Centre $centre, Bill $bill): array => [app(OnlineDesk::class)->start($bill, Country::of($centre->country), route('pay', ['word' => $word, 'back' => 1]))]);

        return $address === null || $address[0] === null ? to_route('pay', $word) : Inertia::location($address[0]);
    }

    /**
     * @param  Closure(Centre, Bill): array<array-key, mixed>  $work
     * @return ?array<array-key, mixed>
     */
    private function within(CentreContext $context, string $word, Closure $work): ?array
    {
        $found = PayLinks::find($word);
        $centre = $found === null ? null : Centre::query()->where('status', 'active')->find($found['centre']);

        return $found === null || $centre === null ? null : $context->run($centre->id, fn (): array => $work($centre, Bill::query()->findOrFail($found['bill'])));
    }
}
