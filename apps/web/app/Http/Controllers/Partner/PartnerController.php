<?php

declare(strict_types=1);

namespace App\Http\Controllers\Partner;

use App\Country\Country;
use App\Http\Controllers\Controller;
use App\Identity\Phone;
use App\Partners\PartnerPages;
use App\Partners\PartnerPerson;
use App\Partners\Partners;
use App\Partners\PartnerTalk;
use App\Partners\PartnerTalks;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;
use RuntimeException;

/** The pages of a company that brings centres. */
final class PartnerController extends Controller
{
    public function __construct(private readonly PartnerPages $pages, private readonly Partners $partners, private readonly PartnerTalks $talks) {}

    public function home(Request $request): Response
    {
        return Inertia::render('partner/Home', [...$this->pages->frame($this->me($request)), 'page' => $this->pages->home($this->me($request)->partner)]);
    }

    public function talks(Request $request): Response
    {
        return Inertia::render('partner/Talks', [...$this->pages->frame($this->me($request)), 'page' => $this->pages->talks($this->me($request)->partner)]);
    }

    public function money(Request $request): Response
    {
        return Inertia::render('partner/Money', [...$this->pages->frame($this->me($request)), 'page' => $this->pages->money($this->me($request)->partner)]);
    }

    public function people(Request $request): Response
    {
        return Inertia::render('partner/People', [...$this->pages->frame($this->me($request)), 'people' => $this->pages->people($this->me($request)->partner)]);
    }

    public function addTalk(Request $request): RedirectResponse
    {
        $said = $request->validate(['name' => ['required', 'string', 'max:120', 'regex:/\p{L}/u'], 'town' => ['required', 'string', 'max:80', 'regex:/\p{L}/u']], ['name.*' => 'Type the name of the practice.', 'town.*' => 'Type the town or suburb.']);
        $this->talks->add($this->me($request)->partner, trim($said['name']), trim($said['town']), $this->me($request));

        return to_route('partner.talks')->with('message', $this->done('It is on your list', 'Write down when you talk again.'));
    }

    public function moveTalk(Request $request, string $partnertalk): RedirectResponse
    {
        $today = Country::of($this->me($request)->partner->country)->today();
        $said = $request->validate(['state' => ['required', Rule::in(PartnerTalk::STATES)], 'note' => ['nullable', 'string', 'max:200'], 'next' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:'.$today->toDateString(), 'before:'.$today->copy()->addYear()->toDateString()]],
            ['state.*' => 'Choose how far you are.', 'note.*' => 'Keep it under 200 letters.', 'next.*' => 'Choose a day from today, within a year.']);
        $this->talks->move($this->me($request)->partner, $partnertalk, $said['state'], trim($said['note'] ?? ''), $said['next'] ?? null, $this->me($request));

        return to_route('partner.talks')->with('message', $this->done('Saved', 'Your colleagues see it too.'));
    }

    public function dropTalk(Request $request, string $partnertalk): RedirectResponse
    {
        $this->talks->drop($this->me($request)->partner, $partnertalk);

        return to_route('partner.talks')->with('message', $this->done('It is off your list', 'Nothing is kept about this practice.'));
    }

    public function answer(Request $request, string $partnerterm): RedirectResponse
    {
        $said = $request->validate(['yes' => ['required', 'boolean'], 'fair' => ['exclude_unless:yes,true', 'accepted'], 'why' => ['exclude_unless:yes,false', 'required', 'string', 'min:3', 'max:200']],
            ['yes.*' => 'Say yes or no.', 'fair.*' => 'We can only work together when this is true.', 'why.*' => 'Write what has to change.']);
        $this->partners->answer($this->me($request)->partner, $partnerterm, $request->boolean('yes'), trim($said['why'] ?? ''), $this->me($request));

        return to_route('partner.money')->with('message', $request->boolean('yes') ? $this->done('It is agreed', 'It counts from the month that stands there.') : $this->done('We read it', 'Somebody of our team calls you.'));
    }

    public function invite(Request $request): RedirectResponse
    {
        $said = $request->validate(['name' => ['required', 'string', 'max:120', 'regex:/\p{L}/u'], 'phone' => ['required', 'string', 'max:30'], 'role' => ['required', Rule::in(['lead', 'helper'])]], ['name.*' => 'Type the name.', 'phone.*' => 'Type the phone number.', 'role.*' => 'Choose what this person may see.']);

        try {
            $phone = Phone::from($said['phone'], $this->me($request)->partner->country);
        } catch (InvalidArgumentException) {
            return back()->withErrors(['phone' => 'Check the number. '.Phone::hint()]);
        }

        $this->partners->invite($this->me($request)->partner, trim($said['name']), $phone, $said['role']);

        return to_route('partner.people')->with('message', $this->done("{$said['name']} is invited", 'The invitation works for 7 days.'));
    }

    public function stop(Request $request, string $partnerperson): RedirectResponse
    {
        $this->partners->stopPerson($this->me($request)->partner, $partnerperson, $this->me($request));

        return to_route('partner.people')->with('message', $this->done('Access is stopped', 'It counts from the next click.'));
    }

    private function me(Request $request): PartnerPerson
    {
        $me = $request->attributes->get(PartnerPerson::class);

        return $me instanceof PartnerPerson ? $me : throw new RuntimeException('No partner is open.');
    }
}
