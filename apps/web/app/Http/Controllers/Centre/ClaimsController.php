<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\Activity\ActivityLog;
use App\Centres\StaffMember;
use App\Claims\Claim;
use App\Claims\ClaimDesk;
use App\Claims\ClaimLink;
use App\Claims\ClaimNumbers;
use App\Claims\ClaimReport;
use App\Claims\ClaimRules;
use App\Claims\ClaimService;
use App\Claims\CodeBook;
use App\Claims\CodeHints;
use App\Claims\CodeLearning;
use App\Claims\CodeTeacher;
use App\Claims\CodeWords;
use App\Claims\LinkReport;
use App\Country\Country;
use App\Look\Looks;
use App\Patients\Patient;
use App\Prices\Money;
use App\Prices\Service;
use App\Refusal;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/** Claims for the medical aid: ask before, confirm the codes, check, finish. Nothing leaves the program from here. */
final class ClaimsController extends CentreController
{
    public function index(Request $request, ClaimReport $report): Response
    {
        $this->here($request, Ability::WorkClaims, Ability::ConfirmCodes, Ability::CheckBenefits);

        return Inertia::render('centre/Claims', [...$this->frame($request), 'board' => $report->board($this->centre($request), $this->me($request))]);
    }

    public function show(Request $request, ClaimReport $report): Response
    {
        return Inertia::render('centre/Claim', [...$this->frame($request), 'claim' => $report->claim($this->claim($request), $this->centre($request), $this->me($request))]);
    }

    /** What stands on the claim, on paper. Only when it is finished. */
    public function paper(Request $request, Looks $looks): Response
    {
        $this->here($request, Ability::WorkClaims);
        $claim = Claim::query()->findOrFail($this->named($request, 'claim'));
        $claim->packet === null && throw new Refusal('This claim is not finished yet.');

        return Inertia::render('centre/ClaimPaper', ['look' => $looks->of($this->centre($request))->front(), 'claim' => ['id' => $claim->id, ...$claim->packet]]);
    }

    /** Looks into the list of the centre while somebody types. */
    public function codes(Request $request, CodeBook $codes): JsonResponse
    {
        $this->here($request, Ability::WorkClaims, Ability::ConfirmCodes);

        return response()->json(['codes' => $codes->find((string) $request->validate(['q' => ['required', 'string', 'max:60']])['q'])]);
    }

    /** Codes whose words stand in the own note too. Only for the person who treated. */
    public function hints(Request $request): JsonResponse
    {
        $claim = $this->claim($request);
        abort_unless(app(CodeHints::class)->on($this->centre($request)), 404);
        abort_unless(app(ClaimDesk::class)->mayConfirm($claim, $this->me($request)), 403);

        return response()->json(app(CodeHints::class)->for($claim, $this->me($request)));
    }

    public function learning(Request $request): Response
    {
        $this->here($request, Ability::ConfirmCodes, Ability::SeeCodeNumbers);
        abort_unless(app(CodeHints::class)->on($this->centre($request)), 404);

        return Inertia::render('centre/CodeLearning', [...$this->frame($request), 'page' => app(CodeLearning::class)->page($this->centre($request), $this->me($request))]);
    }

    public function teach(Request $request, ClaimRules $rules): RedirectResponse
    {
        $this->here($request, Ability::TeachCodes);
        abort_unless(app(CodeHints::class)->on($this->centre($request)), 404);
        $said = $request->validate(['words' => ['required', 'string', 'min:5', 'max:200'], 'codes' => ['required', 'array', 'min:1', "max:{$rules->mostCodes}"], 'codes.*' => ['string', 'max:12', "regex:{$rules->codeForm}", 'distinct'], 'why' => ['required', 'string', 'min:5', 'max:300'], 'made_up' => ['accepted']], ['words.*' => 'Write words that could stand in a note.', 'codes.*' => 'Choose at least one code.', 'why.*' => 'Say why, so that a colleague learns from it.', 'made_up.*' => 'Never copy the note of a patient.']);
        app(CodeTeacher::class)->teach($this->plain($said['words']), array_values($said['codes']), $this->plain($said['why']), $this->me($request));

        return back()->with('message', $this->done('Signed', 'Colleagues see it beside notes with these words, with your name.'));
    }

    public function stopExample(Request $request): RedirectResponse
    {
        $this->here($request, Ability::TeachCodes);
        app(CodeTeacher::class)->stop($this->named($request, 'example'), $this->me($request));

        return back()->with('message', $this->done('Taken out', 'Nobody sees it any more. Codes that were confirmed stay.'));
    }

    public function confirm(Request $request, ClaimDesk $desk, ClaimRules $rules): RedirectResponse
    {
        $claim = $this->claim($request);
        $said = $request->validate(
            ['codes' => ['required', 'array', 'min:1', "max:{$rules->mostCodes}"], 'codes.*.code' => ['required', 'string', 'max:12', "regex:{$rules->codeForm}", 'distinct'], 'codes.*.words' => ['nullable', 'string', 'max:200']],
            ['codes.required' => 'Choose at least one code.', 'codes.max' => "At most {$rules->mostCodes} codes fit on a claim.", 'codes.*.code.regex' => 'This does not look like a code.', 'codes.*' => 'Look at the codes again.'],
        );
        $codes = array_map(fn (array $c): array => ['code' => $c['code'], 'words' => $this->plain($c['words'] ?? '')], array_values($said['codes']));
        $learn = app(CodeHints::class)->on($this->centre($request)) ? app(CodeTeacher::class) : null;
        $before = $learn?->before($claim);
        $desk->confirm($claim->id, $codes, $this->me($request));

        if ($learn !== null) {
            $more = $request->validate(['refused' => ['nullable', 'array', 'max:40'], 'refused.*' => [Rule::in(app(CodeWords::class)->refusals)], 'why' => ['nullable', Rule::in(app(CodeWords::class)->changes)]]);
            $learn->chosen($claim->refresh(), $before, $codes, $more['refused'] ?? [], $more['why'] ?? null, $this->me($request));
        }

        return back()->with('message', $this->done('Confirmed', 'The claim goes on with these codes and your name.'));
    }

    public function ask(Request $request, ClaimDesk $desk): RedirectResponse
    {
        $this->here($request, Ability::WorkClaims);
        $claim = $this->claim($request);
        $desk->ask($claim->id, $this->plain($request->validate(['words' => ['required', 'string', 'min:3', 'max:300']], ['words.*' => 'Write what you want to know.'])['words']), $this->me($request));

        $claim->codes !== null && app(CodeHints::class)->on($this->centre($request)) && app(CodeTeacher::class)->returned($claim, 'asked', $this->me($request));

        return back()->with('message', $this->done('Asked', 'It stands on the page of the person who treated.'));
    }

    public function extra(Request $request, ClaimDesk $desk): RedirectResponse
    {
        $this->here($request, Ability::WorkClaims);
        $said = $request->validate(['auth' => ['nullable', 'string', 'max:40'], 'authUntil' => ['nullable', 'date_format:Y-m-d'], 'referral' => ['nullable', 'string', 'max:120']], ['auth.*' => 'At most 40 letters.', 'authUntil.*' => 'Choose a day.', 'referral.*' => 'At most 120 letters.']);
        $desk->extra($this->claim($request)->id, ['auth' => $this->plain($said['auth'] ?? ''), 'authUntil' => $said['authUntil'] ?? null, 'referral' => $this->plain($said['referral'] ?? '')], $this->me($request));

        return back()->with('message', $this->done('Saved', 'The claim is checked again.'));
    }

    public function ready(Request $request, ClaimDesk $desk, ClaimRules $rules): RedirectResponse
    {
        $this->here($request, Ability::WorkClaims);
        $said = $request->validate(['looked' => ['present', 'array', 'max:40'], 'looked.*' => [Rule::in(array_keys($rules->problems))]]);
        $desk->ready($this->claim($request)->id, array_values($said['looked']), $this->centre($request), $this->me($request));

        return back()->with('message', $this->done('The claim is ready', 'Nothing has left the program yet. Print it, or type it into the website of the medical aid.'));
    }

    public function given(Request $request, ClaimDesk $desk, ClaimRules $rules): RedirectResponse
    {
        $this->here($request, Ability::WorkClaims);
        $said = $request->validate(['way' => ['required', Rule::in(array_keys($rules->words('giveWays')))], 'on' => ['required', 'date_format:Y-m-d'], 'reference' => ['nullable', 'string', 'max:60']], ['way.*' => 'Choose how it was sent.', 'on.*' => 'Choose the day.', 'reference.*' => 'At most 60 letters.']);
        $desk->given($this->claim($request)->id, $said['way'], $said['on'], $this->plain($said['reference'] ?? ''), $this->centre($request), $this->me($request));

        return back()->with('message', $this->done('Written down', 'If the medical aid sends it back, open it again here.'));
    }

    /** Through the link, instead of by hand. */
    public function send(Request $request, ClaimLink $link): RedirectResponse
    {
        $this->linked($request, Ability::WorkClaims);
        $link->send($this->claim($request)->id, $this->centre($request), $this->me($request));

        // The page says where it is. A message would still say "on its way" when the answer is here.
        return back();
    }

    public function again(Request $request, ClaimLink $link): RedirectResponse
    {
        $this->linked($request, Ability::WorkClaims);
        $link->again($this->claim($request)->id, $this->centre($request));

        return back();
    }

    public function stop(Request $request, ClaimLink $link): RedirectResponse
    {
        $this->linked($request, Ability::WorkClaims);
        $link->stop($this->claim($request)->id, $this->plain($request->validate(['words' => ['required', 'string', 'min:3', 'max:300']], ['words.*' => 'Write what the medical aid said.'])['words']), $this->me($request));

        return back()->with('message', $this->done('Now you go on by hand', 'Ask the medical aid first if they have it.'));
    }

    /** What went to the medical aids and came back. */
    public function link(Request $request, LinkReport $report): Response
    {
        $this->linked($request, Ability::WorkClaims);

        return Inertia::render('centre/ClaimLink', [...$this->frame($request), 'page' => $report->page($this->centre($request)), 'mayConnect' => $this->me($request)->may(Ability::ManageConnections)]);
    }

    public function askNow(Request $request, ClaimLink $link): RedirectResponse
    {
        $this->linked($request, Ability::CheckBenefits);
        $link->ask($this->patient($request), $this->centre($request), $this->me($request));

        return back();
    }

    public function back(Request $request, ClaimDesk $desk): RedirectResponse
    {
        $this->here($request, Ability::WorkClaims);
        $said = $request->validate(['words' => ['required', 'string', 'min:3', 'max:300'], 'theirs' => ['boolean'], 'code' => ['boolean']], ['words.*' => 'Write why.']);
        $claim = $this->claim($request);
        $desk->back($claim->id, (bool) ($said['theirs'] ?? false), $this->plain($said['words']), $this->centre($request), $this->me($request));
        ($said['theirs'] ?? false) && ($said['code'] ?? false) && app(CodeHints::class)->on($this->centre($request)) && app(CodeTeacher::class)->returned($claim, 'back', $this->me($request));

        return back()->with('message', $this->done('It is open again', 'Repair it, and finish it once more.'));
    }

    public function close(Request $request, ClaimDesk $desk, ClaimRules $rules): RedirectResponse
    {
        $this->here($request, Ability::WorkClaims);
        $said = $request->validate(['reason' => ['required', Rule::in(array_keys($rules->words('closeReasons')))], 'words' => ['nullable', 'required_if:reason,other', 'string', 'max:300']], ['reason.*' => 'Choose why.', 'words.*' => 'Write why.']);
        $desk->close($this->claim($request)->id, $said['reason'], $this->plain($said['words'] ?? ''), $this->me($request));

        return back()->with('message', $this->done('No claim', 'The bill stays as it is. The patient still owes it.'));
    }

    public function bringIn(Request $request, ClaimDesk $desk): RedirectResponse
    {
        $this->here($request, Ability::WorkClaims);
        $many = $desk->bringIn($this->centre($request));

        return to_route('centre.claims')->with('message', $this->done("{$many} older bills are here now", 'They wait for the codes.'));
    }

    public function person(Request $request, ClaimReport $report): Response
    {
        $this->here($request, Ability::CheckBenefits);

        return Inertia::render('centre/MedicalAid', [...$this->frame($request), 'page' => $report->person($this->patient($request), $this->centre($request))]);
    }

    public function member(Request $request, ClaimDesk $desk): RedirectResponse
    {
        $this->here($request, Ability::CheckBenefits);
        $desk->member($this->patient($request), $this->plain($request->validate(['member' => ['required', 'string', 'min:2', 'max:80']], ['member.*' => 'Type surname and first letters, as on the card.'])['member']));

        return back()->with('message', $this->done('Saved', 'It counts for all claims of this patient.'));
    }

    public function agree(Request $request, ClaimDesk $desk, ClaimRules $rules): RedirectResponse
    {
        $this->here($request, Ability::CheckBenefits);
        $said = $request->validate(['yes' => ['required', 'boolean'], 'way' => ['required', Rule::in(array_keys($rules->words('agreeWays')))]], ['way.*' => 'Choose how the patient said it.', 'yes.*' => 'Choose yes or no.']);
        $desk->agree($this->patient($request), (bool) $said['yes'], $said['way'], $this->centre($request), $this->me($request));

        return back()->with('message', $said['yes'] ? $this->done('Written down', 'The patient can change it at any time.') : $this->done('Written down', 'No claim is sent for this patient. The patient pays.'));
    }

    public function asked(Request $request, ClaimDesk $desk, ClaimRules $rules): RedirectResponse
    {
        $this->here($request, Ability::CheckBenefits);
        $said = $request->validate([
            'way' => ['required', Rule::in(array_diff(array_keys($rules->words('checkWays')), ['link']))], 'active' => ['required', Rule::in(array_keys($rules->words('active')))], 'left' => ['required', Rule::in(array_keys($rules->words('left')))],
            'amount' => ['nullable', 'string', 'max:15'], 'reference' => ['nullable', 'string', 'max:60'], 'words' => ['nullable', 'string', 'max:300'], 'key' => ['required', 'uuid'],
        ], ['way.*' => 'Choose how you asked.', 'active.*' => 'Choose the answer.', 'left.*' => 'Choose the answer.', 'reference.*' => 'At most 60 letters.', 'words.*' => 'At most 300 letters.']);

        try {
            $cents = ($said['amount'] ?? '') === '' ? null : Money::parse((string) $said['amount']);
        } catch (InvalidArgumentException) {
            throw ValidationException::withMessages(['amount' => 'Type an amount, for example 450.']);
        }

        $desk->asked($this->patient($request), ['way' => $said['way'], 'active' => $said['active'], 'left' => $said['left'], 'cents' => $cents, 'reference' => $this->plain($said['reference'] ?? ''), 'words' => $this->plain($said['words'] ?? ''), 'key' => $said['key']], $this->centre($request), $this->me($request));

        return back()->with('message', $this->done('Written down', 'The answer counts for visits of the next days. It is no promise to pay.'));
    }

    public function setup(Request $request, ClaimReport $report): Response
    {
        $this->here($request, Ability::WorkClaims);

        return Inertia::render('centre/ClaimSetup', [...$this->frame($request), 'page' => $report->setup($this->centre($request))]);
    }

    public function numbers(Request $request, ClaimNumbers $numbers, ActivityLog $log): RedirectResponse
    {
        $this->here($request, Ability::WorkClaims);
        $form = Country::of($this->centre($request)->country)->practiceNumber;
        $said = $request->validate(['centre' => ['nullable', 'string', "regex:/{$form}/"], 'people' => ['array', 'max:300'], 'people.*.practice' => ['nullable', 'string', "regex:/{$form}/"], 'people.*.registration' => ['nullable', 'string', 'max:30']], ['centre.*' => 'A practice number has 7 digits.', 'people.*.practice.*' => 'A practice number has 7 digits.', 'people.*.registration.*' => 'At most 30 letters.']);
        $known = StaffMember::query()->pluck('id')->all();
        $people = array_map(fn (array $p): array => ['practice' => (string) ($p['practice'] ?? ''), 'registration' => $this->plain($p['registration'] ?? '')], array_intersect_key($said['people'] ?? [], array_flip($known)));
        $numbers->save(['centre' => (string) ($said['centre'] ?? ''), 'people' => $people]);
        $log->centre($this->me($request), 'claim.numbers', []);

        return back()->with('message', $this->done('Saved', 'The numbers stand on every new claim.'));
    }

    public function service(Request $request, ActivityLog $log): RedirectResponse
    {
        $this->here($request, Ability::WorkClaims);
        $service = Service::query()->findOrFail($this->named($request, 'service'));
        $said = $request->validate(['code' => ['nullable', 'string', 'max:20', 'regex:/^[0-9A-Za-z.\/-]*$/'], 'auth' => ['boolean'], 'referral' => ['boolean']], ['code.*' => 'Use only letters and numbers, at most 20.']);
        ClaimService::query()->updateOrCreate(['service_id' => $service->id], ['code' => strtoupper((string) ($said['code'] ?? '')), 'auth' => (bool) ($said['auth'] ?? false), 'referral' => (bool) ($said['referral'] ?? false)]);
        $log->centre($this->me($request), 'claim.service', ['service' => $service->name]);

        return back()->with('message', $this->done('Saved', "{$service->name} has its code."));
    }

    public function load(Request $request, CodeBook $codes, ClaimRules $rules): RedirectResponse
    {
        $this->here($request, Ability::WorkClaims);
        $said = $request->validate(
            ['title' => ['required', 'string', 'min:3', 'max:100'], 'source' => ['required', 'string', 'min:5', 'max:300'], 'file' => ['required', 'file', 'max:'.intdiv($rules->listMostBytes, 1000)], 'may' => ['accepted']],
            ['title.*' => 'Give the list a name, for example with its year.', 'source.*' => 'Write where it comes from, and why you may use it.', 'file.required' => 'Choose the list.', 'file.*' => 'We cannot read this file, or it is too big.', 'may.*' => 'Say that your centre may use this list.'],
        );
        $file = $request->file('file');
        $list = $codes->load($file instanceof UploadedFile ? (string) $file->get() : '', $this->plain($said['title']), $this->plain($said['source']), $this->me($request));

        return back()->with('message', $this->done("{$list->rows} codes are read", 'It does not count yet. Look at the first lines, then tap Use this list.'));
    }

    public function use(Request $request, CodeBook $codes): RedirectResponse
    {
        $this->here($request, Ability::WorkClaims);
        $codes->use($this->named($request, 'codes'), $this->me($request));

        return back()->with('message', $this->done('This list counts now', 'Open claims are checked with it.'));
    }

    /** For who works with claims, and for the person who treated. */
    private function claim(Request $request): Claim
    {
        $this->here($request, Ability::WorkClaims, Ability::ConfirmCodes);
        $claim = Claim::query()->findOrFail($this->named($request, 'claim'));
        abort_unless($this->me($request)->may(Ability::WorkClaims) || app(ClaimDesk::class)->mayConfirm($claim, $this->me($request)), 403);

        return $claim;
    }

    private function linked(Request $request, Ability $ability): void
    {
        $this->here($request, $ability);
        abort_unless(app(ClaimLink::class)->on($this->centre($request)), 404);
    }

    private function patient(Request $request): Patient
    {
        return Patient::query()->findOrFail($this->named($request, 'patient'));
    }

    private function plain(?string $words): string
    {
        return str((string) $words)->squish()->toString();
    }

    private function here(Request $request, Ability ...$any): void
    {
        abort_unless(array_filter($any, fn (Ability $a): bool => $this->me($request)->may($a)) !== [], 403);
        abort_unless(app(ClaimDesk::class)->on($this->centre($request)), 404);
    }
}
