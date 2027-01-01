<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\Counsel\CounselBook;
use App\Counsel\CounselReport;
use App\Counsel\CounselRoom;
use App\Counsel\ExtraLock;
use App\Country\Country;
use App\Patients\Patient;
use App\Refusal;
use App\Specialists\PeopleCareRules;
use App\Specialists\SpecialistBook;
use App\Updates\Updates;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Private files of a counsellor. Everything with words in it is behind the extra lock. */
final class CounselController extends CentreController
{
    public function index(Request $request): Response
    {
        $this->open($request, Ability::ReadNotes);

        return Inertia::render('centre/CounselBoard', [...$this->frame($request), 'board' => app(CounselReport::class)->board($this->centre($request), $this->me($request)), 'may' => $this->me($request)->may(Ability::Counsel), 'open' => $this->isOpen($request)]);
    }

    public function create(Request $request): Response
    {
        $this->open($request, Ability::Counsel);

        return Inertia::render('centre/CounselNew', [...$this->frame($request), 'patient' => app(SpecialistBook::class)->who($this->patient($request))]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->open($request, Ability::Counsel);
        $said = $request->validate(['key' => ['required', 'uuid'], 'by' => ['required', Rule::in(['patient', 'parent', 'carer'])], 'because' => ['nullable', 'string', 'max:200'], 'limits' => ['accepted']],
            ['by.*' => 'Choose who said yes.', 'limits.*' => 'First say when you cannot keep something to yourself, and ask.']);
        $room = app(CounselBook::class)->begin($this->patient($request), ['by' => $said['by'], 'because' => trim($said['because'] ?? '')], $said['key'], $this->country($request), $this->me($request));

        return to_route('centre.counsel.file', $room->id)->with('message', $this->done('The private file is there', 'Only you can open it.'));
    }

    /** The page before the notes. */
    public function lock(Request $request): Response|RedirectResponse
    {
        $this->open($request, Ability::ReadNotes);
        $room = $this->room($request);

        return $this->isOpen($request) ? to_route('centre.counsel.file', $room->id)
            : Inertia::render('centre/CounselLock', [...$this->frame($request), 'room' => ['id' => $room->id, 'name' => $room->patient->name()], 'minutes' => app(ExtraLock::class)->minutes(), 'byApp' => app(ExtraLock::class)->byApp($this->account($request))]);
    }

    public function unlock(Request $request): RedirectResponse
    {
        $this->open($request, Ability::ReadNotes);
        $room = $this->room($request);
        $code = $request->validate(['code' => ['required', 'string', 'max:200']], ['code.*' => 'Type the code from your app, or your password.'])['code'];
        app(ExtraLock::class)->open($this->account($request), $this->me($request), $code, $request->session());

        return to_route('centre.counsel.file', $room->id);
    }

    /** Somebody is typing. */
    public function awake(Request $request): HttpResponse
    {
        $this->open($request, Ability::ReadNotes);

        return response()->noContent($this->isOpen($request) ? 204 : 423);
    }

    public function close(Request $request): RedirectResponse
    {
        app(ExtraLock::class)->close($request->session());

        return to_route('centre.counsel')->with('message', $this->done('Locked', 'The next look needs a new code.'));
    }

    public function show(Request $request): Response|RedirectResponse
    {
        $this->open($request, Ability::ReadNotes);
        $room = $this->room($request);

        if (! $this->isOpen($request)) {
            return to_route('centre.counsel.lock', $room->id);
        }

        app(CounselBook::class)->looked($room, $this->me($request));
        $file = ExtraLock::inside($this->me($request), fn (): array => app(CounselReport::class)->file($room, $this->centre($request), $this->me($request)));

        return Inertia::render('centre/Counsel', [...$this->frame($request), 'file' => $file]);
    }

    public function talk(Request $request): RedirectResponse
    {
        $said = $request->validate(['key' => ['required', 'uuid'], 'day' => ['required', 'date_format:Y-m-d'], 'told' => ['required', 'string', 'max:6000'], 'think' => ['nullable', 'string', 'max:6000'], 'plan' => ['nullable', 'string', 'max:3000'], 'next' => ['nullable', 'date_format:Y-m-d'], 'corrects' => ['nullable', 'uuid'], 'why' => ['nullable', 'required_with:corrects', 'string', 'max:200']],
            ['day.*' => 'Choose the day of the talk.', 'told.*' => 'Write what the talk was about.', 'why.*' => 'Say why you correct it.', 'next.*' => 'Choose a day.']);
        $body = array_filter(['told' => trim($said['told']), 'think' => trim($said['think'] ?? ''), 'plan' => trim($said['plan'] ?? '')], fn (string $w): bool => $w !== '');

        return $this->write($request, fn (CounselRoom $room) => app(CounselBook::class)->talk($room, $said['day'], $body, $said['next'] ?? null, $said['corrects'] ?? null, trim($said['why'] ?? ''), $said['key'], $this->country($request), $this->me($request)), 'Written down', 'Behind the extra lock. Colleagues see only that there was a talk.');
    }

    public function contact(Request $request, PeopleCareRules $rules): RedirectResponse
    {
        $said = $request->validate(['key' => ['required', 'uuid'], 'how' => ['required', Rule::in(array_keys($rules->counsel['contacts']))], 'words' => ['nullable', 'string', 'max:500'], 'next' => ['nullable', 'date_format:Y-m-d']], ['how.*' => 'Choose what came of it.', 'next.*' => 'Choose a day.']);

        return $this->write($request, fn (CounselRoom $room) => app(CounselBook::class)->contact($room, $said['how'], trim($said['words'] ?? ''), $said['next'] ?? null, $said['key'], $this->country($request), $this->me($request)), 'Written down', isset($said['next']) ? 'It comes up again on the day that you chose.' : 'No next day is set.');
    }

    public function safety(Request $request): RedirectResponse
    {
        $said = $request->validate([
            'key' => ['required', 'uuid'], 'helps' => ['required', 'string', 'max:1500'], 'agreed' => ['required', 'string', 'max:1500'], 'worse' => ['required', 'string', 'max:1500'], 'people' => ['array', 'max:4'], 'people.*.name' => ['required', 'string', 'max:80'], 'people.*.phone' => ['required', 'string', 'regex:/^[0-9 +()-]{3,30}$/'],
            'contact' => ['required', 'date_format:Y-m-d'], 'share' => ['required', Rule::in(['no', 'yes', 'without'])], 'because' => ['nullable', 'required_if:share,without', 'string', 'min:10', 'max:300'],
        ], ['helps.*' => 'Write what helps, in the words of the patient.', 'agreed.*' => 'Write what you agreed.', 'worse.*' => 'Write what the patient does when it gets worse.', 'people.*.name.*' => 'Write the name.', 'people.*.phone.*' => 'Write a phone number.', 'contact.*' => 'Choose the day when you talk again.', 'because.*' => 'Write which danger there is, and why you could not wait for a yes.']);
        $people = array_values(array_map(fn (array $p): array => ['name' => trim($p['name']), 'phone' => trim($p['phone'])], $said['people'] ?? []));
        $body = ['helps' => trim($said['helps']), 'agreed' => trim($said['agreed']), 'worse' => trim($said['worse']), 'people' => $people];
        $yes = ['no' => null, 'yes' => true, 'without' => false][$said['share']];

        return $this->write($request, fn (CounselRoom $room) => app(CounselBook::class)->safety($room, $body, $said['contact'], $yes, trim($said['because'] ?? ''), $said['key'], $this->country($request), $this->me($request)), 'The safety plan is saved', $yes === null ? 'Only you can read it.' : 'The care team finds it in the file of the patient.');
    }

    public function letIn(Request $request): RedirectResponse
    {
        $said = $request->validate(['who' => ['required', 'uuid'], 'until' => ['required', 'date_format:Y-m-d'], 'yes' => ['required', 'string', 'min:5', 'max:200']], ['who.*' => 'Choose a colleague.', 'until.*' => 'Choose a day.', 'yes.*' => 'Write how the patient said yes.']);

        return $this->write($request, fn (CounselRoom $room) => app(CounselBook::class)->letIn($room, $said['who'], $said['until'], trim($said['yes']), $this->country($request), $this->me($request)), 'The colleague can read now', 'Also behind the extra lock. You see each look.');
    }

    public function shut(Request $request): RedirectResponse
    {
        return $this->write($request, fn (CounselRoom $room) => app(CounselBook::class)->shut($room, $this->named($request, 'door'), $this->me($request)), 'Closed', 'The colleague can read nothing any more.');
    }

    public function handOver(Request $request): RedirectResponse
    {
        $said = $request->validate(['to' => ['required', 'uuid'], 'yes' => ['accepted']], ['to.*' => 'Choose the counsellor.', 'yes.*' => 'First ask the patient.']);
        $this->inside($request, fn (CounselRoom $room) => app(CounselBook::class)->handOver($room, $said['to'], $this->me($request)));

        return to_route('centre.counsel')->with('message', $this->done('Handed over', 'You cannot open this file any more.'));
    }

    public function end(Request $request): RedirectResponse
    {
        $this->inside($request, fn (CounselRoom $room) => app(CounselBook::class)->end($room, $this->me($request)));

        return to_route('centre.counsel')->with('message', $this->done('The file is closed', 'It stays locked. You can still read it from the file of the patient.'));
    }

    public function shared(Request $request): Response
    {
        $this->open($request, Ability::ReadNotes);
        $patient = $this->patient($request);
        $book = app(SpecialistBook::class);
        $book->read('counsel_plan', $patient, $this->me($request));

        return Inertia::render('centre/CounselSafety', [...$this->frame($request), 'patient' => $book->who($patient), 'plan' => app(CounselReport::class)->shared($patient, $this->country($request)), 'emergency' => $this->country($request)->emergency]);
    }

    /** @param  Closure(CounselRoom): mixed  $work */
    private function write(Request $request, Closure $work, string $title, string $text): RedirectResponse
    {
        $this->inside($request, $work);

        return to_route('centre.counsel.file', $this->named($request, 'room'))->with('message', $this->done($title, $text));
    }

    /** @param  Closure(CounselRoom): mixed  $work */
    private function inside(Request $request, Closure $work): void
    {
        $this->open($request, Ability::Counsel);
        $room = $this->room($request);
        app(ExtraLock::class)->isOpen($this->me($request), $request->session(), true) || throw new Refusal('The extra lock is closed. Open the file again.');
        ExtraLock::inside($this->me($request), fn (): mixed => $work($room));
    }

    /** Somebody who may not read it hears the same as for a file that does not exist. */
    private function room(Request $request): CounselRoom
    {
        $room = CounselRoom::query()->with('patient')->findOrFail($this->named($request, 'room'));
        abort_unless(app(CounselReport::class)->mayRead($room, $this->me($request), $this->country($request)), 404);

        return $room;
    }

    private function isOpen(Request $request): bool
    {
        return app(ExtraLock::class)->isOpen($this->me($request), $request->session());
    }

    private function patient(Request $request): Patient
    {
        return Patient::query()->findOrFail($this->named($request, 'patient'));
    }

    private function country(Request $request): Country
    {
        return Country::of($this->centre($request)->country);
    }

    private function open(Request $request, Ability $ability): void
    {
        $this->allow($request, $ability);
        abort_unless(app(Updates::class)->has(CounselBook::UPDATE, $this->centre($request)), 404);
    }
}
