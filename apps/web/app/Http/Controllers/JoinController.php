<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Access\RoleBook;
use App\Agents\Agents;
use App\Agents\AgentVisits;
use App\Country\Country;
use App\Identity\Phone;
use App\Joining\Joining;
use App\OwnStart\OwnStartRules;
use App\Packages\PackageWords;
use App\Partners\Partners;
use App\Website\PageCards;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/** The public page where a centre asks to join. No sign-in needed. */
final class JoinController extends Controller
{
    public function __construct(private readonly RoleBook $roles) {}

    public function show(Request $request, Agents $agents, AgentVisits $visits, PageCards $cards): Response
    {
        $by = $request->string('by')->toString();
        $partner = app(Partners::class)->byCode($by);
        $agent = $partner === null ? ($agents->byCode($by) ?? $visits->told($request)['agent'] ?? null) : null;

        return Inertia::render('Join', [
            'partner' => $partner === null ? null : ['name' => $partner->name, 'code' => $partner->code],
            'agent' => $agent === null ? null : ['name' => $agent->name, 'code' => $agent->code],
            'packages' => array_map(fn (array $p): array => ['key' => $p['key'], 'title' => $p['title'], ...Arr::only(app(PackageWords::class)->of($p['key']), ['for'])], $this->roles->packages()),
            'chosen' => in_array($wish = $request->string('package')->toString(), array_column($this->roles->packages(), 'key'), true) ? $wish : '',
            'alone' => app(OwnStartRules::class)->closed() === null ? ['package' => OwnStartRules::PACKAGE, 'freeDays' => app(OwnStartRules::class)->now()['freeDays']] : null,
            'own' => $request->session()->get('join_own') === true, 'sent' => $request->session()->get('join_sent') === true,
        ])->withViewData('card', $cards->join());
    }

    public function store(Request $request, Joining $joining, Agents $agents, AgentVisits $visits): RedirectResponse
    {
        $country = Country::of(config()->string('platform.country'));
        $request->merge(['practice_number' => preg_replace('/\s/', '', $request->string('practice_number')->toString())]);
        $data = $request->validate([
            'package' => ['required', Rule::in(array_column($this->roles->packages(), 'key'))],
            'centre_name' => ['required', 'string', 'max:120', 'regex:/\p{L}/u'],
            'town' => ['required', 'string', 'max:80', 'regex:/\p{L}/u'],
            'practice_number' => ['nullable', "regex:/{$country->practiceNumber}/"],
            'contact_name' => ['required', 'string', 'max:120', 'regex:/\p{L}/u'],
            'phone' => ['required', 'string', 'max:30'], 'email' => ['nullable', 'string', 'email', 'max:190'], 'by' => ['nullable', 'string', 'max:12'],
        ], [
            'package.*' => 'Choose what you are.', 'centre_name.*' => 'Type the name of your practice or centre.', 'town.*' => 'Type the town or suburb.',
            'practice_number.*' => $country->practiceNumberHint, 'contact_name.*' => 'Type your name.', 'phone.*' => 'Type your phone number.', 'email.*' => 'Check the email address, for example name@example.com.',
        ]);

        try {
            $phone = Phone::from($data['phone'], $country->code);
        } catch (InvalidArgumentException) {
            return back()->withErrors(['phone' => 'Check the number. '.Phone::hint()]);
        }

        // Only when the person has read who it is, and did not take it out.
        $partner = app(Partners::class)->byCode($data['by'] ?? '');
        $agent = $partner === null ? $agents->byCode($data['by'] ?? '') : null;
        $told = $visits->told($request);

        $new = $joining->ask([
            'package' => $data['package'], 'centre_name' => trim($data['centre_name']), 'town' => trim($data['town']),
            'practice_number' => ($data['practice_number'] ?? '') === '' ? null : $data['practice_number'], 'contact_name' => trim($data['contact_name']), 'email' => $data['email'] ?? null,
            'partner_id' => $partner?->id, 'agent_id' => $agent?->id,
        ], $phone);
        $new && $agent !== null && $visits->asked($told !== null && $told['agent']->is($agent) ? $told : ['agent' => $agent, 'way' => '', 'post' => '']);

        return to_route('join')->with('join_sent', true)->with('join_own', $data['package'] === OwnStartRules::PACKAGE && app(OwnStartRules::class)->closed() === null);
    }
}
