<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\Lab\LabMachine;
use App\LabMachines\LinkDesk;
use App\LabMachines\LinkRules;
use App\LabMachines\MachineInbox;
use App\LabMachines\MachineLink;
use App\LabMachines\MachineSay;
use App\LabMachines\TalkReport;
use App\Refusal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Machines of the laboratory that send by themselves: what waits for a look, and how each one is set up. */
final class TalkController extends CentreController
{
    public function index(Request $request, TalkReport $report): Response
    {
        $this->here($request);
        abort_unless($this->isInLab($request), 403);

        return Inertia::render('centre/BenchTalk', [...$this->frame($request), 'page' => $report->page($this->centre($request), $this->me($request))]);
    }

    public function take(Request $request, MachineInbox $inbox): RedirectResponse
    {
        $this->open($request, Ability::TypeResults);
        $inbox->take($this->say($request), null, $request->boolean('looked'), false, '', $this->me($request));

        return back()->with('message', $this->done('Confirmed', 'A second person compares and releases it now.'));
    }

    public function away(Request $request, MachineInbox $inbox): RedirectResponse
    {
        $this->open($request, Ability::TypeResults);
        $why = $request->validate(['why' => ['required', 'string', 'min:3', 'max:200']], ['why.*' => 'Say why in a few words.'])['why'];
        $inbox->away($this->say($request), $this->plain($why), $this->me($request));

        return back()->with('message', $this->done('Put away', 'The message itself stays, with your reason.'));
    }

    public function again(Request $request, MachineInbox $inbox): RedirectResponse
    {
        $this->open($request, Ability::TypeResults);
        $inbox->again($this->say($request));

        return back()->with('message', $this->done('Read again', 'With what stands on the lists now.'));
    }

    public function control(Request $request, MachineInbox $inbox): RedirectResponse
    {
        $this->open($request, Ability::TypeResults);
        $said = $request->validate(['words' => ['nullable', 'string', 'max:300'], 'looked' => ['boolean']], ['words.*' => 'Use at most 300 letters.']);
        $r = $inbox->check($this->machine($request), $this->plain($said['words'] ?? ''), $request->boolean('looked'), $this->me($request));

        return back()->with('message', $r['ok']
            ? $this->done('The machine is right', 'Its results can be confirmed now.')
            : ['kind' => 'stopped', 'title' => 'The machine is closed', 'text' => "Do not use it. To test again: {$r['back']}. Already out, and to look at again: {$r['again']}."]);
    }

    /* ---------- How it is set up ---------- */

    public function link(Request $request, TalkReport $report): Response
    {
        $this->open($request, Ability::SetUpLab);

        return Inertia::render('centre/BenchLink', [...$this->frame($request), 'page' => $report->link($this->machine($request), $this->centre($request), $this->isInLab($request)), 'newKey' => $request->session()->get('machine_key')]);
    }

    public function way(Request $request, LinkDesk $desk, LinkRules $rules): RedirectResponse
    {
        $this->open($request, Ability::SetUpLab);
        $said = $request->validate([
            'way' => ['required', Rule::in(array_keys($rules->ways))], 'sample_at' => ['required_if:way,hl7', 'nullable', Rule::in($rules->samplePlaces)], 'plain' => ['nullable', 'string', 'max:60'], 'quiet_hours' => ['nullable', 'integer', 'min:1', 'max:744'],
            'columns' => ['array'], 'columns.*' => ['nullable', 'string', 'max:60'], 'columns.sample' => ['required_if:way,file'], 'columns.code' => ['required_if:way,file'], 'columns.value' => ['required_if:way,file'],
        ], ['way.*' => 'Choose how it talks. It stands in the manual of the machine.', 'sample_at.*' => 'Choose where the number of the tube stands.', 'plain.*' => 'Use at most 60 letters.', 'quiet_hours.*' => 'Type whole hours from 1 to 744, or leave it empty.', 'columns.*' => 'Copy this heading from the file, letter by letter.']);
        $desk->way($this->machine($request), [
            'way' => $said['way'], 'sample_at' => $said['sample_at'] ?? 'OBR-3', 'quiet_hours' => isset($said['quiet_hours']) ? (int) $said['quiet_hours'] : null,
            'columns' => $said['way'] === 'file' ? array_map(fn (string $k): string => trim((string) ($said['columns'][$k] ?? '')), array_combine(array_keys($rules->columns), array_keys($rules->columns))) : [],
            'plain' => array_values(array_unique(array_filter(array_map(trim(...), explode(',', (string) ($said['plain'] ?? ''))), fn (string $s): bool => $s !== ''))),
        ], $this->me($request));

        return back()->with('message', $this->done('Saved', 'It counts from the next message on.'));
    }

    public function codes(Request $request, LinkDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::SetUpLab);
        $said = $request->validate([
            'compared' => ['accepted'], 'codes' => ['array', 'max:200'], 'codes.*.code' => ['required', 'string', 'max:60'], 'codes.*.test' => ['nullable', 'uuid'], 'codes.*.part' => ['nullable', 'string', 'max:40'], 'codes.*.unit' => ['nullable', 'string', 'max:30'],
            'controls' => ['array', 'max:12'], 'controls.*.sample' => ['required', 'string', 'max:60'], 'controls.*.code' => ['required', 'string', 'max:60'], 'controls.*.level' => ['required', 'string', 'max:40'], 'controls.*.unit' => ['nullable', 'string', 'max:30'],
        ], ['compared.*' => 'Compare each line with the manual and the screen of the machine, then tick the box.', 'codes.*.code.*' => 'Type the code as the machine writes it.', 'codes.*' => 'Look at this line again.', 'controls.*.sample.*' => 'Type the number that the machine uses for this control.', 'controls.*.level.*' => 'Choose the control.', 'controls.*' => 'Type the code as the machine writes it.']);
        $text = fn (mixed $s): string => trim(is_string($s) ? $s : '');
        $again = $desk->codes($this->mine($request), array_values(array_map(fn (array $c): array => ['code' => $text($c['code']), 'test' => $text($c['test'] ?? ''), 'part' => $text($c['part'] ?? ''), 'unit' => $text($c['unit'] ?? '')], $said['codes'] ?? [])), array_values(array_map(fn (array $c): array => ['sample' => $text($c['sample']), 'code' => $text($c['code']), 'level' => $text($c['level']), 'unit' => $text($c['unit'] ?? '')], $said['controls'] ?? [])), $this->me($request));

        return back()->with('message', $this->done('Saved', $again === 0 ? 'The next message is read with it.' : ($again === 1 ? 'One message that waited was read again.' : "{$again} messages that waited were read again.")));
    }

    public function key(Request $request, LinkDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::SetUpLab);
        $key = $desk->key($this->mine($request), $this->me($request));

        return to_route('centre.bench.link', $this->named($request, 'machine'))->with('machine_key', $key)->with('message', $this->done('There is a new key', 'An older one does not work any more.'));
    }

    public function stop(Request $request, LinkDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::SetUpLab);
        $desk->stop($this->mine($request), $this->me($request));

        return back()->with('message', $this->done('The key is ended', 'Nothing comes in any more. Results are typed by hand.'));
    }

    private function machine(Request $request): LabMachine
    {
        return LabMachine::query()->findOrFail($this->named($request, 'machine'));
    }

    private function mine(Request $request): MachineLink
    {
        return app(LinkDesk::class)->find($this->machine($request)) ?? throw new Refusal('Write down first how this machine talks.');
    }

    private function say(Request $request): MachineSay
    {
        return MachineSay::query()->findOrFail($this->named($request, 'say'));
    }

    private function plain(string $words): string
    {
        return str($words)->squish()->toString();
    }

    private function isInLab(Request $request): bool
    {
        return $this->me($request)->may(Ability::TypeResults) || $this->me($request)->may(Ability::ReleaseResults);
    }

    private function open(Request $request, Ability $ability): void
    {
        $this->allow($request, $ability);
        $this->here($request);
    }

    private function here(Request $request): void
    {
        abort_unless(app(LinkDesk::class)->on($this->centre($request)), 404);
    }
}
