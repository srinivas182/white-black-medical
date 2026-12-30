<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\Activity\ActivityLog;
use App\Claims\Claim;
use App\Prices\Money;
use App\Proof\AppealDesk;
use App\Proof\ClaimAppeal;
use App\Proof\ClaimAsk;
use App\Proof\ClaimProof;
use App\Proof\DoorDesk;
use App\Proof\ProofDesk;
use App\Proof\ProofReport;
use App\Proof\ProofRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/** Papers that a medical aid asks for, letters that ask again, and who may look from outside. */
final class ProofController extends CentreController
{
    public function index(Request $request): Response
    {
        $this->reads($request);

        return Inertia::render('centre/Proof', [...$this->frame($request), 'page' => app(ProofReport::class)->board($this->centre($request), $this->me($request))]);
    }

    public function show(Request $request): Response
    {
        $this->reads($request);
        $claim = Claim::query()->with(['bill.lines', 'bill.payments', 'bill.creditNote'])->findOrFail($this->named($request, 'claim'));
        $this->me($request)->may(Ability::WorkClaims) || app(ProofDesk::class)->mayRelease($claim, $this->me($request)) || abort(403);

        $page = app(ProofReport::class)->claim($claim, $this->centre($request), $this->me($request));
        // What the doctor reads here before the release is health, so it stands in the log.
        (array) $page['drafts'] !== [] && app(ActivityLog::class)->centre($this->me($request), 'proof.read', ['number' => (string) $claim->bill->number, 'paper' => 'draft'], patientId: $claim->patient_id);

        return Inertia::render('centre/ClaimProof', [...$this->frame($request), 'page' => $page, 'fresh' => $request->session()->get('claim_door')]);
    }

    /** Papers about health are opened one by one, and each time is written down. */
    public function paper(Request $request): Response
    {
        $this->reads($request);
        $paper = ClaimProof::query()->where('state', 'ready')->findOrFail($this->named($request, 'proof'));
        $claim = Claim::query()->with('bill')->findOrFail(ClaimAsk::query()->findOrFail($paper->ask_id)->claim_id);
        $this->me($request)->may(Ability::WorkClaims) || app(ProofDesk::class)->mayRelease($claim, $this->me($request)) || abort(403);
        app(ProofRules::class)->isHealth($paper->kind) && app(ActivityLog::class)->centre($this->me($request), 'proof.read', ['number' => (string) $claim->bill->number, 'paper' => $paper->kind], patientId: $claim->patient_id);

        return Inertia::render('ProofPaper', ['paper' => app(ProofReport::class)->paper($paper, $this->centre($request)), 'back' => route('centre.claim.proof', $claim->id, false)]);
    }

    public function ask(Request $request): RedirectResponse
    {
        $this->works($request);
        $said = $request->validate(['day' => ['required', 'date_format:Y-m-d'], 'until' => ['required', 'date_format:Y-m-d', 'after_or_equal:day'], 'words' => ['required', 'string', 'min:3', 'max:500'], 'kinds' => ['required', 'array', 'min:1'], 'kinds.*' => ['distinct', Rule::in(array_keys(app(ProofRules::class)->papers))]],
            ['day.*' => 'Choose the day on which they asked.', 'until.*' => 'Choose the last day to send it.', 'words.*' => 'Write what they ask, in their words.', 'kinds.*' => 'Choose only what they asked for, at least one.']);
        $id = $this->named($request, 'claim');
        app(ProofDesk::class)->ask($id, ['day' => $said['day'], 'until' => $said['until'], 'words' => $this->plain($said['words']), 'kinds' => array_values($said['kinds'])], $this->centre($request), $this->me($request));

        return $this->to($id, 'Written down', 'Papers about health wait for the person who treated.');
    }

    public function drop(Request $request): RedirectResponse
    {
        $this->works($request);

        return $this->to(app(ProofDesk::class)->drop($this->named($request, 'ask'), $this->me($request)), 'Taken away', 'Nothing was given.');
    }

    public function release(Request $request): RedirectResponse
    {
        $this->treats($request);
        $said = $request->validate(['words' => ['nullable', 'string', 'max:1500'], 'minimum' => ['boolean'], 'needed' => ['boolean'], 'source' => ['nullable', 'uuid'], 'seen' => ['nullable', 'string', 'size:64'], 'looked' => ['accepted']], ['words.*' => 'Write at most 1500 letters.', 'source.*' => 'Choose one.', 'looked.*' => 'Look first, and then tick it.']);

        return $this->to(app(ProofDesk::class)->release($this->named($request, 'proof'), ['words' => trim($said['words'] ?? ''), 'minimum' => $request->boolean('minimum'), 'needed' => $request->boolean('needed'), 'source' => $said['source'] ?? null, 'seen' => (string) ($said['seen'] ?? '')], $this->centre($request), $this->me($request)), 'Released', 'It leaves only after a yes of the patient.');
    }

    public function refuse(Request $request): RedirectResponse
    {
        $this->treats($request);
        $said = $request->validate(['why' => ['required', Rule::in(app(ProofRules::class)->noWhys)]], ['why.*' => 'Choose why.']);

        return $this->to(app(ProofDesk::class)->refuse($this->named($request, 'proof'), $said['why'], $this->centre($request), $this->me($request)), 'Written down', 'This paper is not given.');
    }

    public function agree(Request $request): RedirectResponse
    {
        $this->works($request);
        $said = $request->validate(['yes' => ['required', 'boolean'], 'way' => ['required', 'in:paper,here'], 'read' => ['accepted_if:yes,true']], ['way.*' => 'Choose how the patient said it.', 'read.*' => 'The patient has to read it first.']);
        $yes = $request->boolean('yes');

        return $this->to(app(ProofDesk::class)->agree($this->named($request, 'ask'), $yes, $said['way'], $this->me($request)), $yes ? 'The yes is written down' : 'The no is written down', $yes ? 'Now you can give the papers.' : 'Papers about health stay here.');
    }

    public function give(Request $request): RedirectResponse
    {
        $this->works($request);
        [$way, $on] = $this->wayAndDay($request);

        return $this->to(app(ProofDesk::class)->give($this->named($request, 'ask'), $way, $on, $this->centre($request), $this->me($request)), 'Written down', 'Now it is their turn.');
    }

    public function write(Request $request): RedirectResponse
    {
        $this->works($request);
        $said = $request->validate(['keys' => ['array'], 'keys.*' => ['string', 'distinct', Rule::in(array_column(app(ProofRules::class)->letter, 'key'))], 'own' => ['nullable', 'string', 'max:1000']], ['keys.*' => 'Choose from the list.', 'own.*' => 'Write at most 1000 letters.']);
        $letter = app(AppealDesk::class)->write($this->named($request, 'claim'), array_values($said['keys'] ?? []), trim($said['own'] ?? ''), $this->centre($request), $this->me($request));

        return to_route('centre.claims.letter', $letter->id);
    }

    public function letter(Request $request): Response
    {
        $this->works($request);
        $letter = ClaimAppeal::query()->whereNot('state', 'off')->findOrFail($this->named($request, 'appeal'));

        return Inertia::render('AppealLetter', ['letter' => app(ProofReport::class)->letter($letter, $this->centre($request)), 'sign' => $letter->state === 'draft', 'back' => route('centre.claim.proof', $letter->claim_id, false)]);
    }

    public function sign(Request $request): RedirectResponse
    {
        $this->works($request);
        $said = $request->validate(['seen' => ['required', 'string', 'size:64'], 'looked' => ['accepted']], ['looked.*' => 'Read it first, and then tick it.', 'seen.*' => 'Open the letter again.']);

        return $this->to(app(AppealDesk::class)->sign($this->named($request, 'appeal'), $said['seen'], $this->me($request)), 'The letter is signed', 'Print it and send it, or let them look at it.');
    }

    public function sent(Request $request): RedirectResponse
    {
        $this->works($request);
        [$way, $on] = $this->wayAndDay($request);

        return $this->to(app(AppealDesk::class)->given($this->named($request, 'appeal'), $way, $on, $this->centre($request), $this->me($request)), 'Written down', 'We remind you when they are late.');
    }

    public function result(Request $request): RedirectResponse
    {
        $this->works($request);
        $said = $request->validate(['silent' => ['boolean'], 'amount' => ['nullable', 'string', 'max:15'], 'words' => ['nullable', 'required_unless:silent,true', 'string', 'min:3', 'max:300'], 'on' => ['required', 'date_format:Y-m-d']], ['words.*' => 'Write what they said.', 'on.*' => 'Choose the day.']);

        try {
            $cents = $request->boolean('silent') ? null : (trim((string) ($said['amount'] ?? ''), " 0,.R\u{a0}") === '' ? 0 : Money::parse((string) $said['amount']));
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['amount' => $e->getMessage()]);
        }

        return $this->to(app(AppealDesk::class)->result($this->named($request, 'appeal'), $cents, $this->plain($said['words'] ?? ''), $said['on'], $this->centre($request), $this->me($request)), 'Written down', $cents === null || $cents === 0 ? 'See below what you can do now.' : 'Look if the money is in your account, and write it down in the claim.');
    }

    public function away(Request $request): RedirectResponse
    {
        $this->works($request);

        return $this->to(app(AppealDesk::class)->drop($this->named($request, 'appeal'), $this->me($request)), 'The letter is not sent', 'You can write another one.');
    }

    public function open(Request $request): RedirectResponse
    {
        $this->works($request);
        $said = $request->validate(['name' => ['required', 'string', 'min:3', 'max:80'], 'company' => ['required', 'string', 'min:2', 'max:100'], 'days' => ['required', 'integer', Rule::in(app(ProofRules::class)->doorDays)]], ['name.*' => 'Write the name of one person.', 'company.*' => 'Write where this person works.', 'days.*' => 'Choose how long.']);
        $id = $this->named($request, 'claim');
        $made = app(DoorDesk::class)->open($id, ['name' => $this->plain($said['name']), 'company' => $this->plain($said['company']), 'days' => (int) $said['days']], $this->centre($request), $this->me($request));

        return $this->to($id, 'The page is open', 'Copy the link and the code now. We show them once.')->with('claim_door', [...$made, 'name' => $said['name']]);
    }

    public function stop(Request $request): RedirectResponse
    {
        $this->works($request);

        return $this->to(app(DoorDesk::class)->stop($this->named($request, 'opening'), $this->me($request)), 'It is closed', 'The link opens nothing any more. What they wrote down stays with them.');
    }

    public function answer(Request $request): RedirectResponse
    {
        $this->works($request);
        $said = $request->validate(['words' => ['required', 'string', 'min:2', 'max:500']], ['words.*' => 'Write your answer.']);

        return $this->to(app(DoorDesk::class)->answer($this->named($request, 'asking'), trim($said['words']), $this->me($request)), 'Answered', 'They see it on their page.');
    }

    /** @return array{string, string} */
    private function wayAndDay(Request $request): array
    {
        $said = $request->validate(['way' => ['required', 'in:site,paper'], 'on' => ['required', 'date_format:Y-m-d']], ['way.*' => 'Choose how you sent it.', 'on.*' => 'Choose the day.']);

        return [$said['way'], $said['on']];
    }

    private function plain(string $words): string
    {
        return str($words)->squish()->toString();
    }

    private function to(string $claimId, string $title, string $text): RedirectResponse
    {
        return to_route('centre.claim.proof', $claimId)->with('message', $this->done($title, $text));
    }

    private function reads(Request $request): void
    {
        $this->me($request)->may(Ability::WorkClaims) || $this->allow($request, Ability::ConfirmCodes);
        $this->here($request);
    }

    private function works(Request $request): void
    {
        $this->allow($request, Ability::WorkClaims);
        $this->here($request);
    }

    private function treats(Request $request): void
    {
        $this->allow($request, Ability::ConfirmCodes);
        $this->here($request);
    }

    private function here(Request $request): void
    {
        abort_unless(app(ProofDesk::class)->on($this->centre($request)), 404);
    }
}
