<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Agents\AgentVisits;
use App\Ask\AskDesk;
use App\Ask\Leads;
use App\Ask\OwnFacts;
use App\Ask\SiteAnswers;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Identity\Phone;
use App\Packages\PackageWords;
use App\Shop\VendorMember;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

/** What "Ask me" reads when somebody opens it. Inside no question ever leaves our program. Only the public website has a helper from outside, when HQ has connected one. */
final class AskController extends Controller
{
    public function __construct(private readonly AskDesk $desk, private readonly OwnFacts $facts) {}

    /** For everybody on the website: what HQ wrote, and the prices of today. */
    public function site(PackageWords $packages, Leads $leads, SiteAnswers $helper): JsonResponse
    {
        $today = Country::of(config()->string('platform.country'))->today()->toDateString();

        return response()->json(['answers' => $this->desk->written('site'), 'packages' => $packages->all($today), 'times' => $leads->times(), 'helper' => $helper->isThere()]);
    }

    /** When no written answer fits, and only when HQ has connected a helper. */
    public function help(Request $request, SiteAnswers $helper): JsonResponse
    {
        $said = $request->validate(['words' => ['required', 'string', 'max:120']]);
        $answer = $helper->answer($said['words']);
        // HQ sees what nobody knew.
        $answer === null && $this->desk->missed('site', $said['words']);

        return response()->json(['answer' => $answer]);
    }

    public function centre(Request $request): JsonResponse
    {
        $centre = $request->attributes->get(Centre::class);
        $me = $request->attributes->get(StaffMember::class);
        abort_unless($centre instanceof Centre && $me instanceof StaffMember, 404);

        return $this->give([...$this->facts->ofCentre($centre, $me), ...$this->desk->written('centre')]);
    }

    public function vendor(Request $request): JsonResponse
    {
        $me = $request->attributes->get(VendorMember::class);
        abort_unless($me instanceof VendorMember, 404);

        return $this->give([...$this->facts->ofVendor($me), ...$this->desk->written('vendor')]);
    }

    public function me(Request $request): JsonResponse
    {
        return $this->give([...$this->facts->ofPatient($this->account($request)), ...$this->desk->written('me')]);
    }

    public function written(string $side): JsonResponse
    {
        return $this->give($this->desk->written($side));
    }

    /** Nobody had an answer. On the website it counts by itself, inside only when the person sends it. */
    public function miss(Request $request): Response
    {
        $said = $request->validate(['side' => ['required', Rule::in(AskDesk::SIDES)], 'words' => ['required', 'string', 'max:120']]);
        $said['side'] === 'site' || $request->user() !== null || abort(403);
        $this->desk->missed($said['side'], $said['words']);

        return response()->noContent();
    }

    /** Somebody wants to talk to us, at a time of its choice or as soon as we can. */
    public function call(Request $request, AgentVisits $visits, Leads $leads): JsonResponse
    {
        $said = $request->validate([
            'name' => ['required', 'string', 'max:120', 'regex:/\p{L}/u'], 'phone' => ['required', 'string', 'max:30'], 'kind' => ['required', Rule::in(Leads::KINDS)], 'place' => ['nullable', 'string', 'max:120'], 'town' => ['nullable', 'string', 'max:80'],
            'units' => ['nullable', 'integer', 'between:1,5000'], 'at' => ['nullable', 'date_format:Y-m-d H:i'], 'words' => ['nullable', 'string', 'max:400'],
        ], ['name.*' => 'Type your name.', 'phone.*' => 'Type your phone number.', 'kind.*' => 'Choose what you are.', 'units.*' => 'Type a number.', 'at.*' => 'Choose a time.', 'words.*' => 'Keep it under 400 letters.']);

        try {
            $phone = Phone::from($said['phone'], config()->string('platform.country'));
        } catch (InvalidArgumentException) {
            return response()->json(['errors' => ['phone' => ['Check the number. '.Phone::hint()]]], 422);
        }

        $at = $leads->fromSite(['name' => trim($said['name']), 'kind' => $said['kind'], 'place' => trim($said['place'] ?? ''), 'town' => trim($said['town'] ?? ''), 'units' => isset($said['units']) ? (int) $said['units'] : null, 'words' => $said['words'] ?? null], $phone, $said['at'] ?? null, $visits->told($request)['agent'] ?? null);

        return $at === false ? response()->json(['errors' => ['at' => ['Somebody was faster. Choose another time.']], 'times' => $leads->times()], 422) : response()->json(['ok' => true, 'at' => $at]);
    }

    /** @param  list<array{question: string, answer: string, words: string, web: string}>  $answers */
    private function give(array $answers): JsonResponse
    {
        return response()->json(['answers' => $answers])->header('Cache-Control', 'no-store');
    }
}
