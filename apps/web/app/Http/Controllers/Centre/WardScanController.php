<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\Scans\LabelDesk;
use App\Scans\ScanDesk;
use App\Scans\ScanPages;
use App\Scans\TestSheet;
use App\WardStock\CupboardDesk;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as Plain;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Scans on the ward, own labels, and tests of scanners and printers. Website and care app. */
final class WardScanController extends CentreController
{
    public function index(Request $request): Response|JsonResponse
    {
        $this->open($request, Ability::ScanOnWards);
        $page = app(ScanPages::class)->scan($this->centre($request), $this->me($request));

        return $this->app($request) ? response()->json(['page' => $page]) : Inertia::render('centre/WardScan', [...$this->frame($request), 'scan' => $page]);
    }

    /** By POST, so no code of a patient stands in a history. */
    public function scan(Request $request, ScanDesk $desk): JsonResponse
    {
        $this->open($request, Ability::ScanOnWards);
        $said = $request->validate(['code' => ['required', 'string', 'max:200'], 'stay' => ['nullable', 'uuid'], 'cupboard' => ['nullable', 'uuid'], 'key' => ['required', 'uuid']], ['code.*' => 'Scan a band or a label, or type its number.']);
        [$centre, $me] = [$this->centre($request), $this->me($request)];
        abort_if(isset($said['stay']) && ! $desk->sees($said['stay'], $centre, $me), 404);
        abort_if(isset($said['cupboard']) && ! app(CupboardDesk::class)->sees($said['cupboard'], $centre, $me), 404);

        return response()->json(['scan' => $desk->scan($said['code'], $said['stay'] ?? null, $said['cupboard'] ?? null, $said['key'], $centre, $me)]);
    }

    public function setup(Request $request): Response
    {
        $this->open($request, $this->me($request)->may(Ability::SetUpScans) ? Ability::SetUpScans : Ability::ScanOnWards);

        return Inertia::render('centre/ScanSetup', [...$this->frame($request), 'page' => app(ScanPages::class)->setup($this->centre($request), $this->me($request))]);
    }

    public function device(Request $request, LabelDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::SetUpScans);
        $said = $request->validate(['name' => ['required', 'string', 'min:2', 'max:80'], 'kind' => ['required', Rule::in(['scanner', 'phone', 'printer'])], 'key' => ['required', 'uuid']], ['name.*' => 'Write a name that everybody knows, 2 to 80 letters.', 'kind.*' => 'Choose what it is.']);
        $desk->device($this->plain($said['name']), $said['kind'], $said['key'], $this->me($request));

        return $this->toSetup('It is on the list', $said['kind'] === 'printer' ? 'Print the test sheet with it.' : 'Now test it with the sheet.');
    }

    public function deviceOff(Request $request, LabelDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::SetUpScans);
        $desk->deviceOff($this->named($request, 'scandevice'), $this->me($request));

        return $this->toSetup('Taken off the list', 'Its tests stay written down.');
    }

    public function sheet(Request $request): Response
    {
        $this->open($request, Ability::ScanOnWards);

        return Inertia::render('centre/ScanSheet', ['codes' => TestSheet::paper()]);
    }

    public function test(Request $request): Response
    {
        $this->open($request, Ability::ScanOnWards);

        return Inertia::render('centre/ScanTest', [...$this->frame($request), 'test' => app(ScanPages::class)->test($this->named($request, 'scandevice'), null, $this->centre($request))]);
    }

    public function tested(Request $request, TestSheet $sheet): JsonResponse
    {
        $this->open($request, Ability::ScanOnWards);
        $said = $request->validate(['want' => ['required', 'string', 'max:2'], 'code' => ['required', 'string', 'max:200'], 'printer' => ['nullable', 'uuid'], 'key' => ['required', 'uuid']], ['code.*' => 'Scan the square with this number.']);
        $device = $this->named($request, 'scandevice');
        $out = $sheet->scan($device, $said['printer'] ?? null, $said['want'], $said['code'], $said['key'], $this->me($request));

        // After a wrong one the same number comes again.
        return response()->json(['scan' => $out, 'test' => [...app(ScanPages::class)->test($device, $said['want'], $this->centre($request)), ...($out['result'] === 'right' ? [] : ['next' => $said['want']])]]);
    }

    public function pair(Request $request, LabelDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::WriteScanNames);
        $said = $request->validate(['item' => ['required', 'uuid'], 'name' => ['required', 'string', 'min:2', 'max:120'], 'strength' => ['required', 'string', 'max:60'], 'source' => ['required', 'string', 'min:3', 'max:300'], 'key' => ['required', 'uuid']],
            ['item.*' => 'Choose the box.', 'name.*' => 'Write the name as doctors write it.', 'strength.*' => 'Write the strength as doctors write it.', 'source.*' => 'Write where you know it from, 3 to 300 letters.']);
        $desk->pair($said['item'], $this->plain($said['name']), $this->plain($said['strength']), $this->plain($said['source']), $said['key'], $this->me($request));

        return $this->toSetup('Written down', 'It counts when a second person has signed it.');
    }

    public function sign(Request $request, LabelDesk $desk): RedirectResponse
    {
        $this->open($request, $this->me($request)->may(Ability::WriteScanNames) ? Ability::WriteScanNames : Ability::OrderStayMedicines);
        $desk->sign($this->named($request, 'scanname'), $this->me($request));

        return $this->toSetup('Signed', 'From now on a scan finds it.');
    }

    public function unpair(Request $request, LabelDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::WriteScanNames);
        $desk->unpair($this->named($request, 'scanname'), $this->me($request));

        return $this->toSetup('Taken away', 'A scan does not use it any more.');
    }

    public function size(Request $request, LabelDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::SetUpScans);
        $said = $request->validate(['kind' => ['required', Rule::in(['sheet', 'roll'])], 'width' => ['required', 'integer', 'min:30', 'max:200'], 'height' => ['required', 'integer', 'min:18', 'max:150'], 'margin' => ['required', 'integer', 'min:0', 'max:15'], 'code' => ['required', Rule::in(['bars', 'square'])]],
            ['kind.*' => 'Choose a printer.', 'width.*' => '30 to 200 millimetres.', 'height.*' => '18 to 150 millimetres.', 'margin.*' => '0 to 15 millimetres.', 'code.*' => 'Choose bars or a square.']);
        $desk->resize(['kind' => $said['kind'], 'width' => (int) $said['width'], 'height' => (int) $said['height'], 'margin' => (int) $said['margin'], 'code' => $said['code']], $this->me($request));

        return $this->toSetup('The size is saved', 'Print one label and scan it.');
    }

    /** A label for a thing that lies in a cupboard, or for the cupboard itself. */
    public function label(Request $request, LabelDesk $desk): RedirectResponse
    {
        $this->open($request, $this->me($request)->may(Ability::UseCupboards) ? Ability::UseCupboards : Ability::FillCupboards);
        $id = $this->named($request, 'cupboard');
        abort_unless(app(CupboardDesk::class)->on($this->centre($request)) && app(CupboardDesk::class)->sees($id, $this->centre($request), $this->me($request)), 404);
        $said = $request->validate(['stock' => ['nullable', 'uuid'], 'many' => ['required', 'integer', 'min:1', 'max:60']], ['many.*' => '1 to 60 labels at one time.']);
        $label = isset($said['stock']) ? $desk->thing($id, $said['stock'], $this->me($request)) : $desk->cupboard($id, $this->me($request));

        return to_route('centre.scanlabel', ['scanlabel' => $label->id, 'many' => (int) $said['many'], 'from' => $id]);
    }

    public function labelPaper(Request $request, LabelDesk $desk): Response
    {
        $this->open($request, $this->me($request)->may(Ability::UseCupboards) ? Ability::UseCupboards : Ability::FillCupboards);
        $from = $request->query('from');

        return Inertia::render('centre/ScanLabel', ['label' => $desk->paper($this->named($request, 'scanlabel')), 'many' => max(1, min(60, $request->integer('many', 1))), 'from' => is_string($from) && str()->isUuid($from) ? $from : null]);
    }

    public function css(Request $request, LabelDesk $desk): Plain
    {
        $this->open($request, $this->me($request)->may(Ability::ScanOnWards) ? Ability::ScanOnWards : Ability::SeeCupboards);

        return response($desk->css(), 200, ['Content-Type' => 'text/css; charset=utf-8', 'Cache-Control' => 'no-store, private']);
    }

    private function toSetup(string $title, string $text): RedirectResponse
    {
        return to_route('centre.scansetup')->with('message', $this->done($title, $text));
    }

    private function app(Request $request): bool
    {
        return $request->expectsJson() && ! $request->hasHeader('X-Inertia');
    }

    private function plain(string $words): string
    {
        return str($words)->squish()->toString();
    }

    private function open(Request $request, Ability $needs): void
    {
        abort_unless(app(ScanDesk::class)->on($this->centre($request)), 404);
        $this->allow($request, $needs);
    }
}
