<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\Country\Country;
use App\Finance\Months;
use App\Prices\Money;
use App\Updates\Updates;
use Illuminate\Http\Request;
use InvalidArgumentException;

/** What all pages of finance need. */
trait OpensFinance
{
    private function open(Request $request, Ability $ability = Ability::SeeFinance): void
    {
        app(Updates::class)->has(Months::UPDATE, $this->centre($request)) || abort(404);
        $this->allow($request, $ability);
    }

    private function country(Request $request): Country
    {
        return Country::of($this->centre($request)->country);
    }

    /** The month in the address, or this one. Never one that is still to come. */
    private function month(Request $request, bool $before = false): string
    {
        $now = $this->country($request)->today()->startOfMonth();
        $said = $request->string('month')->toString();
        $month = preg_match('/^20\d\d-(0[1-9]|1[0-2])-01$/', $said) === 1 ? $said : ($before ? $now->copy()->subMonthNoOverflow() : $now)->toDateString();

        return min($month, $now->toDateString());
    }

    /** @param  array<string, string>  $errors  Gets the words when it is not an amount */
    private function cents(Request $request, string $name, array &$errors, bool $empty = false): int
    {
        $typed = $request->string($name)->trim()->toString();

        if ($typed === '' && $empty) {
            return 0;
        }

        try {
            $cents = Money::parse($typed);
            $cents > 0 || $empty || $errors[$name] = 'Type an amount above zero.';

            return $cents;
        } catch (InvalidArgumentException $e) {
            $errors[$name] = $e->getMessage();

            return 0;
        }
    }
}
