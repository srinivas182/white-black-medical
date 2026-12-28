<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\Country\Country;
use App\LabQuality\FixDesk;
use App\LabQuality\LabFix;
use App\LabQuality\LabMethod;
use App\LabQuality\LabMethodVersion;
use App\LabQuality\LabQualityReport;
use App\LabQuality\LabQualityRules;
use App\LabQuality\MethodDesk;
use App\LabQuality\MethodReport;
use App\Look\Looks;
use App\Quality\QualityRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as Plain;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Quality of the own laboratory: in time, corrected, repaired with proof, and methods that everybody has read. */
final class LabQualityController extends CentreController
{
    public function index(Request $request): Response
    {
        $this->keeps($request);

        return Inertia::render('centre/LabQuality', [...$this->frame($request), 'board' => app(LabQualityReport::class)->board($this->centre($request), $this->me($request))]);
    }

    public function paper(Request $request): Response
    {
        $this->keeps($request);
        $today = Country::of($this->centre($request)->country)->today();
        $said = $request->validate(['from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from']], ['from.*' => 'Choose the first day.', 'to.*' => 'Choose the last day. It comes after the first one.']);
        $to = min($said['to'] ?? $today->toDateString(), $today->toDateString());
        // At most one year, so the paper stays readable.
        $from = max(min($said['from'] ?? $today->copy()->subMonths(3)->toDateString(), $to), $today->copy()->parse($to)->subYear()->toDateString());
        $look = app(Looks::class)->of($this->centre($request));

        return Inertia::render('centre/LabQualityPaper', ['page' => app(LabQualityReport::class)->paper($from, $to, $this->centre($request)), 'centre' => $look->name(), 'look' => $look->front(), 'made' => $today->toDateString(), 'by' => $this->me($request)->name]);
    }

    public function open(Request $request): RedirectResponse
    {
        $this->keeps($request);
        $said = $request->validate(['key' => ['required', 'uuid'], 'kind' => ['required', Rule::in(app(LabQualityRules::class)->kinds)], 'about' => ['nullable', 'string', 'max:40', 'regex:/^[0-9a-f-]+$/'], 'title' => ['required', 'string', 'min:5', 'max:160'], 'for' => ['required', 'uuid'], 'due' => ['required', 'date_format:Y-m-d']],
            ['title.*' => 'Say in one sentence what has to become better.', 'for.*' => 'Choose a person.', 'due.*' => 'Choose a day.']);
        $fix = app(FixDesk::class)->open($said['kind'], $said['about'] ?? null, $this->plain($said['title']), $said['for'], $said['due'], $said['key'], $this->centre($request), $this->me($request));

        return to_route('centre.lab-quality.fix', $fix->id)->with('message', $this->done("Repair {$fix->number} is open", 'Next: why it happened, and what we do.'));
    }

    public function fix(Request $request): Response
    {
        $this->inside($request);

        return Inertia::render('centre/LabFix', [...$this->frame($request), 'fix' => app(LabQualityReport::class)->fix(LabFix::query()->findOrFail($this->named($request, 'repair')), $this->centre($request), $this->me($request))]);
    }

    public function plan(Request $request): RedirectResponse
    {
        $this->inside($request);
        $said = $request->validate(['cause' => ['required', Rule::in(array_keys(app(QualityRules::class)->causes()))], 'why' => ['required', 'string', 'min:5', 'max:500'], 'what' => ['required', 'string', 'min:5', 'max:500']], ['cause.*' => 'Choose what fits best.', 'why.*' => 'Write what happened, without a name.', 'what.*' => 'Write what you change.']);
        app(FixDesk::class)->plan($id = $this->named($request, 'repair'), $said['cause'], $this->plain($said['why']), $this->plain($said['what']), $this->me($request));

        return to_route('centre.lab-quality.fix', $id)->with('message', $this->done('Written down', 'When it is done, come back with proof that it worked.'));
    }

    public function proof(Request $request): RedirectResponse
    {
        $this->inside($request);
        app(FixDesk::class)->done($id = $this->named($request, 'repair'), $this->plain($request->validate(['proof' => ['required', 'string', 'min:5', 'max:500']], ['proof.*' => 'Write how you know that it worked.'])['proof']), $this->me($request));

        return to_route('centre.lab-quality.fix', $id)->with('message', $this->done('Done', 'Somebody else looks at the proof now.'));
    }

    public function judge(Request $request): RedirectResponse
    {
        $this->keeps($request);
        $said = $request->validate(['worked' => ['required', 'boolean'], 'words' => ['nullable', 'required_if:worked,false', 'string', 'max:300']], ['worked.*' => 'Say if it worked.', 'words.*' => 'Write what is missing.']);
        $worked = $request->boolean('worked');
        app(FixDesk::class)->judge($id = $this->named($request, 'repair'), $worked, $this->plain($said['words'] ?? ''), $this->me($request));

        return to_route('centre.lab-quality.fix', $id)->with('message', $worked ? $this->done('Closed', 'It stays in the list, with everything that was done.') : $this->done('It goes on', 'It stands with the same person again.'));
    }

    public function hand(Request $request): RedirectResponse
    {
        $this->keeps($request);
        $said = $request->validate(['for' => ['required', 'uuid'], 'due' => ['required', 'date_format:Y-m-d']], ['for.*' => 'Choose a person.', 'due.*' => 'Choose a day.']);
        app(FixDesk::class)->hand($id = $this->named($request, 'repair'), $said['for'], $said['due'], $this->centre($request), $this->me($request));

        return to_route('centre.lab-quality.fix', $id)->with('message', $this->done('Changed', 'The person sees it on the list.'));
    }

    public function methods(Request $request): Response
    {
        $this->inside($request);

        return Inertia::render('centre/LabMethods', [...$this->frame($request), 'page' => app(MethodReport::class)->page($this->centre($request), $this->me($request))]);
    }

    public function method(Request $request): Response
    {
        $this->inside($request);

        return Inertia::render('centre/LabMethod', [...$this->frame($request), 'method' => app(MethodReport::class)->one(LabMethod::query()->findOrFail($this->named($request, 'guide')), $this->centre($request), $this->me($request))]);
    }

    public function save(Request $request): RedirectResponse
    {
        $this->keeps($request);
        $most = app(LabQualityRules::class)->number('mostPdfMb');
        $said = $request->validate(['id' => ['nullable', 'uuid'], 'name' => ['required', 'string', 'min:3', 'max:120'], 'tests' => ['array', 'max:200'], 'tests.*' => ['uuid', 'distinct'], 'words' => ['nullable', 'string', 'max:20000'], 'changed' => ['nullable', 'string', 'max:300'], 'pdf' => ['nullable', 'file', 'mimetypes:application/pdf', 'max:'.(1024 * $most)], 'keep_pdf' => ['boolean']],
            ['name.*' => 'Type the name of the method.', 'words.*' => 'Use at most 20 000 letters, or add it as a PDF.', 'changed.*' => 'Use at most 300 letters.', 'pdf.*' => "Choose a PDF of at most {$most} MB."]);
        $file = $request->file('pdf');
        $version = app(MethodDesk::class)->save($said['id'] ?? null, $this->plain($said['name']), array_values($said['tests'] ?? []), trim($said['words'] ?? ''), $this->plain($said['changed'] ?? ''), $file === null ? null : (string) $file->get(), $request->boolean('keep_pdf'), $this->me($request));

        return to_route('centre.lab-quality.method', $version->method_id)->with('message', $this->done("Version {$version->number} is saved", 'Now somebody else reads it and approves it. Until then the old one counts.'));
    }

    public function approve(Request $request): RedirectResponse
    {
        $this->keeps($request);
        $said = $request->validate(['seen' => ['required', 'string', 'max:24'], 'until' => ['required', 'date_format:Y-m-d'], 'looked' => ['accepted']], ['until.*' => 'Choose until when it counts.', 'looked.*' => 'Read all of it first.']);
        $version = app(MethodDesk::class)->approve($this->named($request, 'edition'), $said['seen'], $said['until'], $this->centre($request), $this->me($request));

        return to_route('centre.lab-quality.method', $version->method_id)->with('message', $this->done("Version {$version->number} counts now", 'Everybody who does this test is asked to read it.'));
    }

    public function read(Request $request): RedirectResponse
    {
        $this->inside($request);
        $request->validate(['understood' => ['accepted']], ['understood.*' => 'Read it first, then tick the box. Ask if something is not clear.']);
        app(MethodDesk::class)->read($id = $this->named($request, 'edition'), $this->me($request));

        return to_route('centre.lab-quality.method', LabMethodVersion::query()->findOrFail($id)->method_id)->with('message', $this->done('Thank you', 'It is written down that you have read it.'));
    }

    public function stop(Request $request): RedirectResponse
    {
        $this->keeps($request);
        app(MethodDesk::class)->stop($this->named($request, 'guide'));

        return to_route('centre.lab-quality.methods')->with('message', $this->done('Not used any more', 'Old versions stay for whoever inspects.'));
    }

    /** Always as a file to save, never opened inside our pages. */
    public function pdf(Request $request): Plain
    {
        $this->inside($request);
        $version = MethodDesk::version($this->named($request, 'edition'), 'lab');
        abort_if($version->pdf_print === null, 404);
        $version->state === 'draft' && $this->allow($request, Ability::KeepLab);

        return response(app(MethodDesk::class)->pdf($version), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => "attachment; filename=\"method-version-{$version->number}.pdf\"", 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'no-store']);
    }

    private function plain(string $words): string
    {
        return str($words)->squish()->toString();
    }

    private function keeps(Request $request): void
    {
        $this->allow($request, Ability::KeepLab);
        $this->here($request);
    }

    private function inside(Request $request): void
    {
        abort_unless(FixDesk::inLab($this->me($request)), 403);
        $this->here($request);
    }

    private function here(Request $request): void
    {
        abort_unless(app(FixDesk::class)->on($this->centre($request)), 404);
    }
}
