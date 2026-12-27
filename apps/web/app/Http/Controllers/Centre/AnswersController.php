<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\Claims\AnswerReport;
use App\Claims\Claim;
use App\Claims\ClaimAnswers;
use App\Claims\ClaimLink;
use App\Claims\ClaimRules;
use App\Claims\CollectAnswerJob;
use App\Claims\SendTogether;
use App\Prices\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/** Claims together to the medical aids, what they answer, and every last day. */
final class AnswersController extends CentreController
{
    public function index(Request $request): Response
    {
        $this->here($request);

        return Inertia::render('centre/ClaimAnswers', [...$this->frame($request), 'page' => app(AnswerReport::class)->board($this->centre($request)), 'left' => $request->session()->get('claims_left', [])]);
    }

    public function send(Request $request): RedirectResponse
    {
        $this->here($request);
        $most = app(ClaimRules::class)->answers['mostSend'];
        $said = $request->validate(['ids' => ['required', 'array', 'min:1', "max:{$most}"], 'ids.*' => ['uuid', 'distinct']], ['ids.*' => "Choose at least one claim, and at most {$most}."]);
        $done = app(SendTogether::class)->send(array_values($said['ids']), $this->centre($request), $this->me($request));
        $request->session()->flash('claims_left', $done['left']);
        $claims = $done['sent'] === 1 ? '1 claim is' : "{$done['sent']} claims are";

        return to_route('centre.claims.answers')->with('message', $done['sent'] === 0 ? ['kind' => 'stopped', 'title' => 'Nothing was sent', 'text' => 'See below what each one needs.']
            : $this->done("{$claims} on the way", $done['left'] === [] ? "Group {$done['number']}. Most medical aids say within a minute if they have it." : 'Some stay here. See below what they need.'));
    }

    /** Do not wait for the next round. */
    public function look(Request $request): RedirectResponse
    {
        $this->here($request);
        $jobs = app(ClaimLink::class)->awaiting($this->centre($request), true);
        array_map(fn (string $id) => CollectAnswerJob::dispatch($this->centre($request)->id, $id)->afterCommit(), $jobs);

        return to_route('centre.claims.answers')->with('message', $this->done($jobs === [] ? 'Nothing waits at the link' : 'We ask now', $jobs === [] ? 'Answers to claims that you sent by hand come on paper or by email.' : 'New answers come up here in a moment.'));
    }

    /** Typed from the statement of the medical aid. */
    public function store(Request $request): RedirectResponse
    {
        $this->here($request);
        $claim = Claim::query()->with('bill.lines')->findOrFail($this->named($request, 'claim'));
        $said = $request->validate([
            'key' => ['required', 'uuid'], 'day' => ['required', 'date_format:Y-m-d'], 'reference' => ['nullable', 'string', 'max:60'], 'needs' => ['boolean'], 'words' => ['nullable', 'required_if:needs,true', 'string', 'max:300'],
            'lines' => ['required', 'array', "size:{$claim->bill->lines->count()}"], 'lines.*.amount' => ['nullable', 'string', 'max:15'], 'lines.*.words' => ['nullable', 'string', 'max:300'],
        ], ['day.*' => 'Choose the day of the answer.', 'words.*' => 'Write what they want to know.', 'lines.*' => 'Look at the lines again.']);
        $needs = $request->boolean('needs');
        $lines = [];

        foreach (array_values($said['lines']) as $i => $l) {
            $cents = $needs ? 0 : $this->cents((string) ($l['amount'] ?? ''), "lines.{$i}.amount");
            $asked = $claim->bill->lines[$i]->amount_cents;
            $cents > $asked && throw ValidationException::withMessages(["lines.{$i}.amount" => 'This is more than you asked for. Look at the statement again.']);
            ! $needs && $cents < $asked && trim((string) ($l['words'] ?? '')) === '' && throw ValidationException::withMessages(["lines.{$i}.words" => 'Write the reason, as it stands on the statement.']);
            $lines[] = ['cents' => $cents, 'code' => '', 'words' => $this->plain($l['words'] ?? '')];
        }

        app(ClaimAnswers::class)->byHand($claim->id, ['number' => '', 'day' => $said['day'], 'reference' => $this->plain($said['reference'] ?? ''), 'needs' => $needs, 'words' => $needs ? $this->plain($said['words'] ?? '') : '', 'lines' => $lines], $said['key'], $this->centre($request), $this->me($request));

        return to_route('centre.claim', $claim->id)->with('message', $this->done('The answer is written down', 'See below what comes next.'));
    }

    public function book(Request $request): RedirectResponse
    {
        $this->here($request);
        $id = $this->named($request, 'claim');
        $said = $request->validate(['answer' => ['required', 'uuid'], 'amount' => ['nullable', 'string', 'max:15'], 'seen' => ['accepted']], ['seen.*' => 'Look first, and then tick it.']);
        $cents = $this->cents((string) ($said['amount'] ?? ''), 'amount');
        app(ClaimAnswers::class)->book($id, $said['answer'], $cents, $this->centre($request), $this->me($request));

        return to_route('centre.claim', $id)->with('message', $this->done('Written down', $cents === 0 ? 'Now decide about the rest.' : 'The payment stands on the bill.'));
    }

    public function more(Request $request): RedirectResponse
    {
        $this->here($request);
        $id = $this->named($request, 'claim');
        app(ClaimAnswers::class)->more($id, $this->plain($request->validate(['words' => ['required', 'string', 'min:3', 'max:300']], ['words.*' => 'Write what you sent.'])['words']), $this->centre($request), $this->me($request));

        return to_route('centre.claim', $id)->with('message', $this->done('Written down', 'The medical aid has 30 days again.'));
    }

    private function cents(string $typed, string $field): int
    {
        try {
            return trim($typed) === '' || trim($typed, " 0,.R\u{a0}") === '' ? 0 : Money::parse($typed);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages([$field => $e->getMessage()]);
        }
    }

    private function plain(?string $words): string
    {
        return str($words ?? '')->squish()->toString();
    }

    private function here(Request $request): void
    {
        $this->allow($request, Ability::WorkClaims);
        abort_unless(app(ClaimAnswers::class)->on($this->centre($request)), 404);
    }
}
