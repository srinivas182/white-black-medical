<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\Access\RoleBook;
use App\Country\Country;
use App\Wards\AccessDesk;
use App\Wards\AdmissionDesk;
use App\Wards\BandDesk;
use App\Wards\WardGate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as Plain;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Who opens patients of which ward, and the size of a band. */
final class WardAccessController extends CentreController
{
    public function index(Request $request): Response
    {
        $this->allow($request, Ability::CheckOpenings);
        $this->on($request);

        return Inertia::render('centre/WardAccess', [...$this->frame($request), 'page' => app(AccessDesk::class)->page($this->centre($request), $this->me($request))]);
    }

    public function rule(Request $request, RoleBook $roles): RedirectResponse
    {
        $this->allow($request, Ability::SetWardAccess);
        $this->on($request);
        $minutes = ['required', 'integer', 'between:0,720'];
        $said = $request->validate(['on' => ['required', 'boolean'], 'before' => $minutes, 'after' => $minutes, 'open' => ['required', 'integer', 'between:5,1440'], 'always' => ['present', 'array', 'max:80'], 'always.*' => [Rule::in($roles->keys())], 'words' => ['required', 'string', 'min:5', 'max:200']],
            ['before.*' => 'Write minutes, 0 to 720.', 'after.*' => 'Write minutes, 0 to 720.', 'open.*' => 'Write minutes, 5 to 1440.', 'words.*' => 'Write who decided it, for example the clinical lead and the lawyer.']);
        app(AccessDesk::class)->rule((bool) $said['on'], (int) $said['before'], (int) $said['after'], (int) $said['open'], array_values($said['always']), $this->plain($said['words']), $this->me($request));

        return to_route('centre.wardaccess')->with('message', $said['on'] ? $this->done('It counts from now on', 'Tell everybody on the wards, also how to open a patient in an emergency.') : $this->done('It is off', 'Everybody opens patients of every ward again, as their role allows.'));
    }

    /** At the closed door. */
    public function open(Request $request): RedirectResponse
    {
        $me = $this->me($request);
        abort_unless($me->may(Ability::SeeStays) || $me->may(Ability::SeePatients), 403);
        $this->on($request);
        $said = $request->validate(['patient' => ['required', 'uuid'], 'why' => ['required', 'string', 'min:5', 'max:300']], ['why.*' => 'Write in a few words why you need it now.']);
        app(WardGate::class)->open($this->centre($request), $me, $said['patient'], $this->plain($said['why']));
        $to = $request->session()->pull('ward_door');

        return redirect(is_string($to) && str_starts_with($to, '/centre/') ? $to : route('centre.beds', absolute: false))->with('message', $this->done('It is open', 'Your reason is written down. Somebody looks at it later.'));
    }

    public function look(Request $request): RedirectResponse
    {
        $this->allow($request, Ability::CheckOpenings);
        $this->on($request);
        $said = $request->validate(['right' => ['required', 'boolean'], 'words' => ['nullable', 'string', 'max:300']]);
        $words = $this->plain($said['words'] ?? '');
        app(AccessDesk::class)->look($this->named($request, 'peek'), (bool) $said['right'], $words === '' ? null : $words, $this->me($request));

        return to_route('centre.wardaccess')->with('message', $this->done($said['right'] ? 'It was right' : 'Written down', $said['right'] ? 'It stands there with your name.' : 'Talk with this person. Does a patient have to be told? Ask your information officer.'));
    }

    public function bands(Request $request): Response
    {
        $this->allow($request, Ability::SetUpWards);
        $this->taken($request);
        $desk = app(BandDesk::class);
        $s = $desk->settings();

        return Inertia::render('centre/BandSetup', [...$this->frame($request), 'page' => [...$desk->size(), 'printer' => $s->printer, 'saved' => $s->exists, 'tested' => $s->tested_at?->copy()->setTimezone(Country::of($this->centre($request)->country)->timezone)->format('Y-m-d H:i'), 'example' => $desk->example($this->centre($request))]]);
    }

    public function saveBands(Request $request): RedirectResponse
    {
        $this->allow($request, Ability::SetUpWards);
        $this->taken($request);
        $said = $request->validate(['kind' => ['required', Rule::in(['sheet', 'roll'])], 'width' => ['required', 'integer', 'between:12,60'], 'length' => ['required', 'integer', 'between:80,300'], 'margin' => ['required', 'integer', 'between:0,10'], 'code' => ['required', Rule::in(['bars', 'square'])], 'turned' => ['required', 'boolean'], 'printer' => ['nullable', 'string', 'max:80']],
            ['width.*' => 'Write 12 to 60 millimetres.', 'length.*' => 'Write 80 to 300 millimetres.', 'margin.*' => 'Write 0 to 10 millimetres.']);
        $printer = $this->plain($said['printer'] ?? '');
        app(BandDesk::class)->save(['kind' => $said['kind'], 'width' => (int) $said['width'], 'length' => (int) $said['length'], 'margin' => (int) $said['margin'], 'code' => $said['code'], 'turned' => $said['kind'] === 'roll' && $said['turned'], 'printer' => $printer === '' ? null : $printer], $this->me($request));

        return to_route('centre.bandsetup')->with('message', $this->done('The size is saved', 'Now print the test band, and scan it.'));
    }

    public function testPaper(Request $request): Response
    {
        $this->allow($request, Ability::SetUpWards);
        $this->taken($request);

        return Inertia::render('centre/BandPaper', ['band' => app(BandDesk::class)->example($this->centre($request))]);
    }

    public function tested(Request $request): RedirectResponse
    {
        $this->allow($request, Ability::SetUpWards);
        $this->taken($request);
        $good = app(BandDesk::class)->tested((string) $request->validate(['code' => ['required', 'string', 'max:40']], ['code.*' => 'Scan the test band.'])['code'], $this->me($request));

        return to_route('centre.bandsetup')->with('message', $good ? $this->done('The scanner reads it', 'Bands of this size can be used.') : ['kind' => 'stopped', 'title' => 'This is not the code of the test band', 'text' => 'Print it again, larger or darker, and scan it once more.']);
    }

    public function size(Request $request): Plain
    {
        abort_unless($this->me($request)->may(Ability::SeeStays) || $this->me($request)->may(Ability::SetUpWards), 403);
        $this->taken($request);

        return response(app(BandDesk::class)->paper(), 200, ['Content-Type' => 'text/css; charset=utf-8', 'Cache-Control' => 'no-store, private']);
    }

    private function plain(string $typed): string
    {
        return str($typed)->squish()->toString();
    }

    private function on(Request $request): void
    {
        abort_unless(app(WardGate::class)->on($this->centre($request)), 404);
    }

    private function taken(Request $request): void
    {
        abort_unless(app(AdmissionDesk::class)->on($this->centre($request)), 404);
    }
}
