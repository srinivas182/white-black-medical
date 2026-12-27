<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\Checks\ChecksReport;
use App\Checks\ChecksRules;
use App\Checks\Mark;
use App\Checks\Marks;
use App\Checks\PolicyReport;
use App\Checks\RiskDesk;
use App\Country\Country;
use App\LabQuality\LabQualityRules;
use App\LabQuality\MethodDesk;
use App\Look\Looks;
use App\Quality\QualityReport;
use App\Quality\QualityTask;
use App\Quality\TaskDesk;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as Plain;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Photos and proof of walks, policies, risks and the folder for an inspection. Website and care app. */
final class ChecksController extends CentreController
{
    /** For the care app: all that is needed to walk, also without internet. */
    public function pack(Request $request): JsonResponse
    {
        $this->open($request);
        $board = app(QualityReport::class)->board($this->centre($request), $this->me($request));

        return response()->json(['pack' => app(ChecksReport::class)->pack($this->centre($request), $this->me($request), $board['lists'], $board['tasks'])])->header('Cache-Control', 'no-store, private');
    }

    public function photo(Request $request): Plain
    {
        $this->open($request);
        $mark = Mark::query()->findOrFail($this->named($request, 'mark'));
        $me = $this->me($request);
        // Whoever walks, whoever has to repair it, and who leads.
        $me->may(Ability::LookAround) || QualityTask::query()->where('for_id', $me->id)->where(fn ($q) => $q->whereKey($mark->task_id)->orWhere(fn ($q) => $q->whereNotNull('round_id')->where('round_id', $mark->round_id)))->exists() || abort(403);

        return response(app(Marks::class)->read($mark) ?? abort(404), 200, ['Content-Type' => 'image/jpeg', 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'no-store, private']);
    }

    public function away(Request $request): RedirectResponse
    {
        $this->open($request, Ability::HandleSafety);
        app(Marks::class)->away($this->named($request, 'mark'), $this->said($request, 'why', 'Say why, for example: a person is on it.'), $this->me($request));

        return back()->with('message', $this->done('The photo is erased', 'That there was one, and why it is gone, stays written down.'));
    }

    public function judge(Request $request): RedirectResponse
    {
        $this->open($request, Ability::HandleSafety);
        $said = $request->validate(['fine' => ['required', 'boolean'], 'words' => ['nullable', 'required_if:fine,false,0', 'string', 'max:300']], ['words.*' => 'Say what is missing.']);
        app(TaskDesk::class)->judge($this->named($request, 'task'), $request->boolean('fine'), $this->plain($said['words'] ?? ''), $this->me($request));

        return back()->with('message', $request->boolean('fine') ? $this->done('It is fine', 'Your name stands next to it.') : $this->done('Back on the list', 'The colleague sees what is missing.'));
    }

    public function policies(Request $request): Response
    {
        $this->open($request);

        return Inertia::render('centre/Policies', [...$this->frame($request), 'page' => app(PolicyReport::class)->page($this->centre($request), $this->me($request))]);
    }

    public function policy(Request $request): Response
    {
        $this->open($request);

        return Inertia::render('centre/Policy', [...$this->frame($request), 'policy' => $this->policyPage($request)]);
    }

    public function policyInApp(Request $request): JsonResponse
    {
        $this->open($request);

        return response()->json(['policy' => $this->policyPage($request)])->header('Cache-Control', 'no-store, private');
    }

    public function savePolicy(Request $request): RedirectResponse
    {
        $this->open($request, Ability::HandleSafety);
        $most = app(LabQualityRules::class)->number('mostPdfMb');
        $said = $request->validate(['id' => ['nullable', 'uuid'], 'name' => ['required', 'string', 'min:3', 'max:120'], 'tests' => ['array', 'max:60'], 'tests.*' => ['string', 'distinct', Rule::in($this->roles->keys())], 'words' => ['nullable', 'string', 'max:20000'], 'changed' => ['nullable', 'string', 'max:300'], 'pdf' => ['nullable', 'file', 'mimetypes:application/pdf', 'max:'.(1024 * $most)], 'keep_pdf' => ['boolean']],
            ['name.*' => 'Type the name of the policy.', 'tests.*' => 'Choose roles of your team.', 'words.*' => 'Use at most 20 000 letters, or add it as a PDF.', 'changed.*' => 'Use at most 300 letters.', 'pdf.*' => "Choose a PDF of at most {$most} MB."]);
        $file = $request->file('pdf');
        $version = app(MethodDesk::class)->save($said['id'] ?? null, $this->plain($said['name']), [], trim($said['words'] ?? ''), $this->plain($said['changed'] ?? ''), $file === null ? null : (string) $file->get(), $request->boolean('keep_pdf'), $this->me($request), 'policy', array_values($said['tests'] ?? []));

        return to_route('centre.policy', $version->method_id)->with('message', $this->done("Version {$version->number} is saved", 'Now somebody else reads it and approves it. Until then the old one counts.'));
    }

    public function approve(Request $request): RedirectResponse
    {
        $this->open($request, Ability::HandleSafety);
        $alone = PolicyReport::alone($this->me($request)) && MethodDesk::version($this->named($request, 'edition'), 'policy')->made_by === $this->me($request)->id;
        $said = $request->validate(['seen' => ['required', 'string', 'max:24'], 'until' => ['required', 'date_format:Y-m-d'], 'looked' => ['accepted'], 'alone' => [$alone ? 'required' : 'nullable', 'string', 'min:3', 'max:200']], ['until.*' => 'Choose until when it counts.', 'looked.*' => 'Read all of it first.', 'alone.*' => 'Say why nobody else can read it.']);
        $version = app(MethodDesk::class)->approve($this->named($request, 'edition'), $said['seen'], $said['until'], $this->centre($request), $this->me($request), 'policy', $alone ? $this->plain($said['alone'] ?? '') : null);

        return to_route('centre.policy', $version->method_id)->with('message', $this->done("Version {$version->number} counts now", 'It stands on the list of everybody who has to read it.'));
    }

    public function read(Request $request): RedirectResponse|JsonResponse
    {
        $this->open($request);
        $request->validate(['understood' => ['accepted']], ['understood.*' => 'Read all of it first. Ask when something is not clear.']);
        app(MethodDesk::class)->read($id = $this->named($request, 'edition'), $this->me($request), 'policy');

        return $request->is('api/*') ? $this->pack($request) : to_route('centre.policy', MethodDesk::version($id, 'policy')->method_id)->with('message', $this->done('Thank you', 'It is written down that you have read this version.'));
    }

    public function stopPolicy(Request $request): RedirectResponse
    {
        $this->open($request, Ability::HandleSafety);
        app(MethodDesk::class)->stop($this->named($request, 'policy'), 'policy');

        return to_route('centre.policies')->with('message', $this->done('Not used any more', 'Old versions stay for whoever inspects.'));
    }

    public function nudge(Request $request): RedirectResponse
    {
        $this->open($request, Ability::HandleSafety);
        $asked = app(PolicyReport::class)->nudge($this->centre($request), $this->me($request));

        return to_route('centre.policies')->with('message', $asked === 0 ? $this->done('Nobody was asked', 'Everybody who is missing was asked in the last '.app(ChecksRules::class)->number('remindDays').' days already.') : $this->done($asked === 1 ? 'One colleague was asked' : "{$asked} colleagues were asked", 'The message says only that there is something to read.'));
    }

    public function pdf(Request $request): Plain
    {
        $this->open($request);
        $version = MethodDesk::version($this->named($request, 'edition'), 'policy');
        abort_if($version->pdf_print === null, 404);
        $version->state === 'current' || $this->allow($request, Ability::HandleSafety);

        return response(app(MethodDesk::class)->pdf($version), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => "attachment; filename=\"policy-version-{$version->number}.pdf\"", 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'no-store']);
    }

    public function risks(Request $request): Response
    {
        $this->open($request, Ability::LookAround);

        return Inertia::render('centre/Risks', [...$this->frame($request), 'page' => app(ChecksReport::class)->risks($this->centre($request), $this->me($request))]);
    }

    public function addRisk(Request $request): RedirectResponse
    {
        $this->open($request, Ability::HandleSafety);
        $said = $request->validate(['key' => ['required', 'uuid'], 'title' => ['required', 'string', 'min:5', 'max:200'], ...$this->riskRules($request)], ['title.*' => 'Say what can go wrong.', ...self::riskWords()]);
        app(RiskDesk::class)->add(['title' => $this->plain($said['title']), 'plan' => $this->plain($said['plan']), 'likely' => (int) $said['likely'], 'bad' => (int) $said['bad'], 'for' => $said['for'], 'look' => $said['look'], 'key' => $said['key']], $this->centre($request)->id, $this->me($request));

        return to_route('centre.risks')->with('message', $this->done('On the list', 'Give somebody a task if something has to change.'));
    }

    public function lookRisk(Request $request): RedirectResponse
    {
        $this->open($request, Ability::HandleSafety);
        $said = $request->validate(['words' => ['required', 'string', 'min:3', 'max:300'], 'over' => ['boolean'], ...$this->riskRules($request)], ['words.*' => 'Say what you saw.', ...self::riskWords()]);
        app(RiskDesk::class)->look($this->named($request, 'risk'), ['plan' => $this->plain($said['plan']), 'likely' => (int) $said['likely'], 'bad' => (int) $said['bad'], 'for' => $said['for'], 'look' => $said['look'], 'words' => $this->plain($said['words']), 'over' => $request->boolean('over')], $this->me($request));

        return to_route('centre.risks')->with('message', $this->done('Written down', 'What was thought before stays in the history.'));
    }

    public function scale(Request $request): RedirectResponse
    {
        $this->open($request, Ability::HandleSafety);
        $said = $request->validate(['likely' => ['required', 'array', 'size:3'], 'likely.*' => ['required', 'string', 'max:40'], 'bad' => ['required', 'array', 'size:3'], 'bad.*' => ['required', 'string', 'max:40']], ['likely.*' => 'Write three words, from rare to often.', 'bad.*' => 'Write three words, from small to very bad.']);
        app(RiskDesk::class)->words(array_map($this->plain(...), array_values($said['likely'])), array_map($this->plain(...), array_values($said['bad'])));

        return to_route('centre.risks')->with('message', $this->done('Saved', 'All risks show your words now.'));
    }

    public function folder(Request $request): Response
    {
        $this->open($request, Ability::HandleSafety);
        $today = Country::of($this->centre($request)->country)->today();
        $rules = app(ChecksRules::class);
        $day = fn (string $name, Carbon $else): string => preg_match('/^\d{4}-\d{2}-\d{2}$/', $v = $request->string($name)->toString()) === 1 && strtotime($v) !== false ? $v : $else->toDateString();
        $to = min($day('to', $today), $today->toDateString());
        $from = max(min($day('from', $today->copy()->subMonthsNoOverflow($rules->number('folderMonths'))), $to), Carbon::parse($to)->subDays($rules->number('folderDaysMost'))->toDateString());

        return Inertia::render('centre/ProofFolder', ['by' => $this->me($request)->name, 'look' => app(Looks::class)->of($this->centre($request))->front(), 'folder' => app(ChecksReport::class)->folder($this->centre($request), $from, $to)]);
    }

    /** @return array<string, mixed> */
    private function policyPage(Request $request): array
    {
        return app(PolicyReport::class)->one(MethodDesk::of('policy')->findOrFail($this->named($request, 'policy')), $this->centre($request), $this->me($request));
    }

    /** @return array<string, mixed> */
    private function riskRules(Request $request): array
    {
        $today = Country::of($this->centre($request)->country)->today();

        return ['plan' => ['required', 'string', 'min:3', 'max:500'], 'likely' => ['required', 'integer', 'between:1,3'], 'bad' => ['required', 'integer', 'between:1,3'], 'for' => ['required', 'uuid'], 'look' => ['required', 'date_format:Y-m-d', 'after:'.$today->toDateString(), 'before:'.$today->copy()->addDays(400)->toDateString()]];
    }

    /** @return array<string, string> */
    private static function riskWords(): array
    {
        return ['plan.*' => 'Say what you do about it.', 'likely.*' => 'Choose how likely it is.', 'bad.*' => 'Choose how bad it would be.', 'for.*' => 'Choose who watches it.', 'look.*' => 'Choose a day in the next year.'];
    }

    private function said(Request $request, string $name, string $words): string
    {
        return $this->plain((string) $request->validate([$name => ['required', 'string', 'min:3', 'max:200']], ["{$name}.*" => $words])[$name]);
    }

    private function plain(string $words): string
    {
        return str($words)->squish()->toString();
    }

    private function open(Request $request, Ability $ability = Ability::ReportIncident): void
    {
        abort_unless(app(Marks::class)->on($this->centre($request)), 404);
        $this->allow($request, $ability);
    }
}
