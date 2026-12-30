<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\Monitors\MonitorDesk;
use App\Monitors\MonitorPages;
use App\Monitors\MonitorRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Numbers from monitors: with one patient, and the list of the monitors. */
final class MonitorController extends CentreController
{
    private const array KEY = ['key' => ['required', 'uuid']];

    public function index(Request $request, MonitorPages $pages): Response
    {
        $this->open($request, Ability::SeeTheatre);

        return Inertia::render('centre/Monitors', [...$this->frame($request), 'page' => $pages->list($this->centre($request), $this->me($request)), 'newKey' => $request->session()->get('monitor_key'), 'place' => $this->centre($request)->id]);
    }

    public function add(Request $request, MonitorDesk $desk): RedirectResponse
    {
        return $this->keep($request, null, $desk);
    }

    public function change(Request $request, MonitorDesk $desk): RedirectResponse
    {
        return $this->keep($request, $this->named($request, 'monitor'), $desk);
    }

    public function codes(Request $request, MonitorDesk $desk, MonitorRules $rules): RedirectResponse
    {
        $this->open($request, Ability::SetUpMonitors);
        $said = $request->validate(['compared' => ['accepted'], 'codes' => ['required', 'array', 'max:60'], 'codes.*.code' => ['required', 'string', 'max:60'], 'codes.*.sign' => ['nullable', Rule::in(array_keys($rules->signs))], 'codes.*.unit' => ['nullable', 'string', 'max:20']],
            ['compared.*' => 'Compare each line with the screen of the monitor, then tick the box.', 'codes.required' => 'Write down at least one code.', 'codes.*.code.*' => 'Type the code as the monitor writes it.', 'codes.*' => 'Look at this line again.']);
        $text = fn (mixed $s): string => trim(is_string($s) ? $s : '');
        $desk->codes($this->named($request, 'monitor'), array_values(array_map(fn (array $c): array => ['code' => $text($c['code']), 'sign' => $text($c['sign'] ?? ''), 'unit' => $text($c['unit'] ?? '')], $said['codes'])), $this->me($request));

        return $this->kept('Saved', 'It counts from the next number on.');
    }

    public function key(Request $request, MonitorDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::SetUpMonitors);
        $key = $desk->key($id = $this->named($request, 'monitor'), $this->me($request));

        return $this->kept('There is a new key', 'An older one does not work any more.')->with('monitor_key', ['id' => $id, 'key' => $key]);
    }

    public function stop(Request $request, MonitorDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::SetUpMonitors);
        $desk->stop($this->named($request, 'monitor'), $this->me($request));

        return $this->kept('The key is ended', 'Nothing comes in any more. Write by hand.');
    }

    /* ---------- One operation ---------- */

    public function show(Request $request, MonitorPages $pages): Response
    {
        $this->open($request, Ability::SeeTheatre);

        return Inertia::render('centre/TheatreNumbers', [...$this->frame($request), 'file' => $pages->case($this->named($request, 'theatrecase'), $this->centre($request), $this->me($request))]);
    }

    public function connect(Request $request, MonitorDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::ConnectMonitors);
        $said = $request->validate([...self::KEY, 'monitor' => ['required', 'uuid'], 'over' => ['required', 'boolean']], ['monitor.*' => 'Choose the monitor.']);
        $desk->connect($id = $this->named($request, 'theatrecase'), $said['monitor'], (bool) $said['over'], $said['key'], $this->me($request));

        return $this->one($id, 'Connected', 'Wait for the first numbers. Then compare them with the screen.');
    }

    public function same(Request $request, MonitorDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::ConnectMonitors);
        $said = $request->validate(['same' => ['required', 'boolean']]);
        $desk->same($id = $this->named($request, 'theatrecase'), $this->named($request, 'monitorlink'), (bool) $said['same'], $this->me($request));

        return $said['same'] ? $this->one($id, 'Compared', 'With your name and the time.') : to_route('centre.theatre.numbers', $id)->with('message', ['kind' => 'stopped', 'title' => 'This monitor is not connected any more', 'text' => 'Its numbers are not shown here. Look at the name on the device, and connect the right one.']);
    }

    public function end(Request $request, MonitorDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::ConnectMonitors);
        $desk->end($id = $this->named($request, 'theatrecase'), $this->named($request, 'monitorlink'), $this->me($request));

        return $this->one($id, 'Not connected any more', 'What came until now stays.');
    }

    public function type(Request $request, MonitorDesk $desk, MonitorRules $rules): RedirectResponse
    {
        $this->open($request, Ability::ConnectMonitors);
        $said = $request->validate([...self::KEY, 'values' => ['required', 'array:'.implode(',', array_keys($rules->signs))], 'values.*' => ['nullable', 'string', 'max:7'], 'carbon' => ['required', Rule::in($rules->signs['carbon']['units'])], 'at' => ['nullable', 'date_format:Y-m-d H:i']], ['values.*' => 'Look at this number again.', 'at.*' => 'Choose the day and the time.']);
        $desk->type($id = $this->named($request, 'theatrecase'), array_filter(array_map(fn (mixed $v): string => trim((string) $v), $said['values']), fn (string $v): bool => $v !== ''), $said['carbon'], $said['at'] ?? null, $said['key'], $this->centre($request), $this->me($request));

        return $this->one($id, 'Written down', 'It stands there as typed, with your name.');
    }

    public function wrong(Request $request, MonitorDesk $desk, MonitorRules $rules): RedirectResponse
    {
        $this->open($request, Ability::ConnectMonitors);
        $said = $request->validate([...self::KEY, 'sign' => ['nullable', Rule::in(array_keys($rules->signs))], 'since' => ['required', 'date_format:Y-m-d H:i'], 'till' => ['required', 'date_format:Y-m-d H:i'], 'words' => ['required', 'string', 'min:3', 'max:200']], ['since.*' => 'Choose from when.', 'till.*' => 'Choose until when.', 'words.*' => 'Write why, for example: the clip had fallen off.']);
        $desk->wrong($id = $this->named($request, 'theatrecase'), $said['sign'] ?? null, $said['since'], $said['till'], $this->plain($said['words']), $said['key'], $this->centre($request), $this->me($request));

        return $this->one($id, 'Crossed out', 'The numbers stay readable, with your reason.');
    }

    public function right(Request $request, MonitorDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::ConnectMonitors);
        $desk->right($id = $this->named($request, 'theatrecase'), $this->named($request, 'monitormark'), $this->me($request));

        return $this->one($id, 'They count again', 'Your name stands beside it.');
    }

    private function keep(Request $request, ?string $id, MonitorDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::SetUpMonitors);
        $said = $request->validate(['name' => ['required', 'string', 'min:2', 'max:80'], 'place' => ['required', 'string', 'min:2', 'max:80'], 'serial' => ['nullable', 'string', 'max:60'], 'machine' => ['nullable', 'uuid']], ['name.*' => 'Write the name that is stuck on the device.', 'place.*' => 'Write in which room it stands.', 'serial.*' => 'At most 60 letters.']);
        $desk->save($id, ['name' => $this->plain($said['name']), 'place' => $this->plain($said['place']), 'serial' => $this->plain((string) ($said['serial'] ?? '')), 'machine' => $said['machine'] ?? null], $this->me($request));

        return $this->kept('Saved', $id === null ? 'Now make its key, and say what its codes mean.' : 'The list is up to date.');
    }

    private function one(string $id, string $title, string $text): RedirectResponse
    {
        return to_route('centre.theatre.numbers', $id)->with('message', $this->done($title, $text));
    }

    private function kept(string $title, string $text): RedirectResponse
    {
        return to_route('centre.theatre.monitors')->with('message', $this->done($title, $text));
    }

    private function plain(string $words): string
    {
        return str($words)->squish()->toString();
    }

    private function open(Request $request, Ability $ability): void
    {
        $this->allow($request, $ability);
        abort_unless(app(MonitorDesk::class)->on($this->centre($request)), 404);
    }
}
