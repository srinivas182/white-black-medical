<?php

declare(strict_types=1);

namespace App\Http\Controllers\Hq;

use App\Access\HqAbility;
use App\Country\Country;
use App\Identity\Phone;
use App\Partners\Partner;
use App\Partners\PartnerPages;
use App\Partners\Partners;
use App\Prices\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/** Companies that bring centres. Sales writes what is agreed, finance agrees and pays. */
final class PartnersController extends HqController
{
    public function index(Request $request, PartnerPages $pages): Response
    {
        $this->reads($request);

        return Inertia::render('hq/Partners', [...$this->frame($request), 'may' => $this->may($request), 'page' => $pages->hq()]);
    }

    public function show(Request $request, string $partner, PartnerPages $pages): Response
    {
        $this->reads($request);

        return Inertia::render('hq/Partner', [...$this->frame($request), 'may' => $this->may($request), 'page' => $pages->one(Partner::query()->findOrFail($partner), $this->me($request))]);
    }

    public function store(Request $request, Partners $partners): RedirectResponse
    {
        $this->writes($request);
        $said = $request->validate(['name' => ['required', 'string', 'max:120', 'regex:/\p{L}/u'], 'town' => ['required', 'string', 'max:80', 'regex:/\p{L}/u'], 'person' => ['required', 'string', 'max:120', 'regex:/\p{L}/u'], 'phone' => ['required', 'string', 'max:30']],
            ['name.*' => 'Type the name of the company.', 'town.*' => 'Type the town.', 'person.*' => 'Type who leads there.', 'phone.*' => 'Type the phone number.']);

        try {
            $phone = Phone::from($said['phone'], config()->string('platform.country'));
        } catch (InvalidArgumentException) {
            return back()->withErrors(['phone' => 'Check the number. '.Phone::hint()]);
        }

        $partner = $partners->open(trim($said['name']), trim($said['town']), trim($said['person']), $phone, $this->me($request));

        return to_route('hq.partner', $partner->id)->with('message', $this->done("{$partner->name} is a partner", 'The person has 7 days to sign in. Now write what you agree.'));
    }

    public function propose(Request $request, string $partner, Partners $partners): RedirectResponse
    {
        $this->writes($request);
        $request->merge(['percent' => str_replace(',', '.', $request->string('percent')->trim()->toString())]);
        $said = $request->validate(['from' => ['required', 'date_format:Y-m'], 'percent' => ['required', 'numeric', 'between:0,100', 'decimal:0,1'], 'once' => ['required', 'string', 'max:20'], 'months' => ['required', 'integer', 'between:1,120'], 'target' => ['required', 'integer', 'between:0,10000'], 'words' => ['required', 'string', 'min:10', 'max:600']],
            ['from.*' => 'Choose the month.', 'percent.*' => 'Type a number from 0 to 100, for example 7,5.', 'once.*' => 'Type an amount. 0 is fine.', 'months.*' => 'Type for how many months of a centre, 1 to 120.', 'target.*' => 'Type how many new centres in three months. 0 is fine.', 'words.*' => 'Write what the partner does for it.']);

        try {
            $once = Money::parse($said['once']);
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['once' => $e->getMessage()]);
        }

        $partners->propose(Partner::query()->findOrFail($partner), ['from_month' => "{$said['from']}-01", 'percent' => (float) $said['percent'], 'once_cents' => $once, 'months' => (int) $said['months'], 'target' => (int) $said['target'], 'words' => trim($said['words'])], $this->me($request));

        return $this->to($partner, 'It is written', 'Now somebody who looks after invoices reads it.');
    }

    public function second(Request $request, string $partner, string $partnerterm, Partners $partners): RedirectResponse
    {
        $this->pays($request);
        $partners->second(Partner::query()->findOrFail($partner), $partnerterm, $this->me($request));

        return $this->to($partner, 'You agreed', 'Now the partner reads it and says yes or no.');
    }

    public function drop(Request $request, string $partner, string $partnerterm, Partners $partners): RedirectResponse
    {
        $this->reads($request);
        $partners->dropTerm(Partner::query()->findOrFail($partner), $partnerterm, $this->why($request), $this->me($request));

        return $this->to($partner, 'It does not count', 'What was agreed before goes on.');
    }

    public function end(Request $request, string $partner, Partners $partners): RedirectResponse
    {
        $this->writes($request);
        $partners->close(Partner::query()->findOrFail($partner), $this->why($request), $this->me($request));

        return $this->to($partner, 'The partner is ended', 'The link does not work any more. Centres stay with us, and fees go on until you end each one.');
    }

    public function endCentre(Request $request, string $partner, string $centre, Partners $partners): RedirectResponse
    {
        $this->writes($request);
        $partners->endCentre(Partner::query()->findOrFail($partner), $centre, $this->why($request), $this->me($request));

        return $this->to($partner, 'This centre does not count any more', 'Nothing changes for the centre.');
    }

    public function paper(Request $request, string $partner, Partners $partners): RedirectResponse
    {
        $this->pays($request);
        $seen = (int) $request->validate(['seen' => ['required', 'integer']])['seen'];
        $paper = $partners->paper(Partner::query()->findOrFail($partner), $seen, $this->me($request));

        return $this->to($partner, "Paper {$paper->number} is written", 'The partner sees it and sends you an invoice. Then somebody else pays it at the bank.');
    }

    public function paid(Request $request, string $partner, string $partnerpaper, Partners $partners): RedirectResponse
    {
        $this->pays($request);
        $today = Country::of(config()->string('platform.country'))->today();
        $day = $request->validate(['on' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.$today->toDateString(), 'after:'.$today->copy()->subYear()->toDateString()]], ['on.*' => 'Choose the day on which the bank sent it.'])['on'];
        $partners->paid(Partner::query()->findOrFail($partner), $partnerpaper, $day, $this->me($request));

        return $this->to($partner, 'Written down', 'The partner sees the day.');
    }

    public function invite(Request $request, string $partner, Partners $partners): RedirectResponse
    {
        $this->writes($request);
        $said = $request->validate(['name' => ['required', 'string', 'max:120', 'regex:/\p{L}/u'], 'phone' => ['required', 'string', 'max:30']], ['name.*' => 'Type the name.', 'phone.*' => 'Type the phone number.']);

        try {
            $phone = Phone::from($said['phone'], config()->string('platform.country'));
        } catch (InvalidArgumentException) {
            return back()->withErrors(['phone' => 'Check the number. '.Phone::hint()]);
        }

        $partners->invite(Partner::query()->findOrFail($partner), trim($said['name']), $phone, 'lead');

        return $this->to($partner, "{$said['name']} is invited", 'The invitation works for 7 days.');
    }

    public function stopPerson(Request $request, string $partner, string $partnerperson, Partners $partners): RedirectResponse
    {
        $this->writes($request);
        $partners->stopPerson(Partner::query()->findOrFail($partner), $partnerperson, null);

        return $this->to($partner, 'Access is stopped', 'It counts from the next click.');
    }

    /** @return array{write: bool, pay: bool} */
    private function may(Request $request): array
    {
        return ['write' => $this->me($request)->may(HqAbility::KeepPartners), 'pay' => $this->me($request)->may(HqAbility::HandleInvoices)];
    }

    private function reads(Request $request): void
    {
        abort_unless(app(Partners::class)->isThere(), 404);
        abort_unless($this->me($request)->may(HqAbility::KeepPartners) || $this->me($request)->may(HqAbility::HandleInvoices), 403);
    }

    private function writes(Request $request): void
    {
        $this->reads($request);
        $this->allow($request, HqAbility::KeepPartners);
    }

    private function pays(Request $request): void
    {
        $this->reads($request);
        $this->allow($request, HqAbility::HandleInvoices);
    }

    private function why(Request $request): string
    {
        return trim($request->validate(['why' => ['required', 'string', 'min:3', 'max:300']], ['why.*' => 'Write why. It stays readable.'])['why']);
    }

    private function to(string $partner, string $title, string $text): RedirectResponse
    {
        return to_route('hq.partner', $partner)->with('message', $this->done($title, $text));
    }
}
