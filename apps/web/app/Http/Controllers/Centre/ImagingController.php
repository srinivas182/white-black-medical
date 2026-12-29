<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\Activity\ActivityLog;
use App\Country\Country;
use App\Imaging\ImageBook;
use App\Imaging\ImageExam;
use App\Imaging\ImageMachine;
use App\Imaging\ImageOrder;
use App\Imaging\ImageReading;
use App\Imaging\ImageReport;
use App\Imaging\ImageRules;
use App\Imaging\ImageSetup;
use App\Imaging\ReadReport;
use App\Patients\Patient;
use App\Updates\Updates;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as Download;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Pictures from machines: who comes when, may this person go in, and what the machine gave. */
final class ImagingController extends CentreController
{
    public function index(Request $request, ImageReport $report): Response|RedirectResponse
    {
        $this->here($request);

        // Whoever only keeps the list of machines has no business with names of patients.
        if (! $this->me($request)->may(Ability::SeeImages)) {
            return to_route('centre.imaging.setup');
        }

        return Inertia::render('centre/Imaging', [...$this->frame($request), 'reading' => app(ImageReading::class)->on($this->centre($request)) && app(ReadReport::class)->mayRead($this->me($request)), 'board' => $report->board($this->centre($request), $this->me($request), $request->string('day')->limit(10, '')->toString())]);
    }

    public function patient(Request $request, ImageReport $report): Response
    {
        $this->open($request, Ability::SeeImages);
        abort_unless($this->me($request)->may(Ability::SeePatients) || $this->me($request)->may(Ability::ReadNotes), 403);

        return Inertia::render('centre/ImagingPatient', [...$this->frame($request), 'file' => $report->file($this->who($request), $this->centre($request), $this->me($request)), 'doubts' => $request->session()->get('doubts', [])]);
    }

    /** From the page of pictures, or from the note without leaving it. */
    public function order(Request $request, ImageBook $book): RedirectResponse|JsonResponse
    {
        $this->here($request);
        $me = $this->me($request);
        abort_unless(($me->may(Ability::SeePatients) || $me->may(Ability::ReadNotes)) && ($me->may(Ability::OrderImages) || $me->may(Ability::PlanImages)), 403);
        $said = $request->validate([
            'key' => ['required', 'uuid'], 'exam' => ['required', 'uuid'], 'side' => ['nullable', Rule::in(['left', 'right', 'both'])], 'reason' => ['required', 'string', 'min:3', 'max:300'], 'urgent' => ['boolean'],
            'from' => ['nullable', 'string', 'max:80'], 'fromNumber' => ['nullable', 'string', 'max:30'], 'sure' => ['boolean'],
        ], ['exam.*' => 'Choose what has to be pictured.', 'side.*' => 'Choose left, right or both.', 'reason.*' => 'Write why, and what you want to know.']);
        $patient = $this->who($request);
        $made = $book->order($patient, ['exam' => $said['exam'], 'side' => $said['side'] ?? '', 'reason' => str($said['reason'])->squish()->toString(), 'urgent' => $request->boolean('urgent'), 'from' => str($said['from'] ?? '')->squish()->toString(), 'fromNumber' => str($said['fromNumber'] ?? '')->squish()->toString(), 'sure' => $request->boolean('sure'), 'key' => $said['key']], $this->centre($request), $me);

        if ($request->expectsJson()) {
            return response()->json($made instanceof ImageOrder ? ['order' => ['number' => $made->number]] : ['doubts' => $made], $made instanceof ImageOrder ? 201 : 200);
        }

        return $made instanceof ImageOrder
            ? to_route('centre.imaging.patient', $patient->id)->with('message', $this->done("Order {$made->number} is written down", 'Now it needs a time at the machine.'))
            : back()->with('doubts', $made)->with('message', ['kind' => 'stopped', 'title' => 'Look again', 'text' => 'Nothing is ordered yet. There is a picture like this already.']);
    }

    public function show(Request $request, ImageReport $report): Response
    {
        $this->open($request, Ability::SeeImages);

        return Inertia::render('centre/ImagingOrder', [...$this->frame($request), 'order' => $report->one($order = $this->one($request), $this->centre($request), $this->me($request)), 'side' => $order->state === 'done' ? app(ReadReport::class)->side($order, $this->centre($request), $this->me($request)) : null, 'doubts' => $request->session()->get('doubts', [])]);
    }

    public function plan(Request $request, ImageBook $book): RedirectResponse
    {
        $this->open($request, Ability::PlanImages);
        $said = $request->validate(['machine' => ['required', 'uuid'], 'at' => ['required', 'date_format:Y-m-d H:i']], ['machine.*' => 'Choose a machine.', 'at.*' => 'Choose a time.']);
        $book->plan($this->one($request), $said['machine'], Carbon::parse($said['at'], Country::zone())->utc(), $this->me($request));

        return back()->with('message', $this->done('It has a time', 'Tell the patient the time, and how to prepare.'));
    }

    public function arrived(Request $request, ImageBook $book): RedirectResponse
    {
        $this->open($request, Ability::PlanImages);
        $book->arrived($this->one($request), $this->me($request));

        return back()->with('message', $this->done('Is here', 'The person at the machine sees it now.'));
    }

    public function check(Request $request, ImageBook $book, ImageRules $rules): RedirectResponse
    {
        $this->open($request, Ability::TakeImages);
        $said = $request->validate([
            'born' => ['required', 'date_format:Y-m-d'], 'way' => ['required', Rule::in(array_keys($rules->ways))], 'part' => ['accepted'], 'answers' => ['nullable', 'array', 'max:30'], 'answers.*' => [Rule::in(['yes', 'no', 'unknown'])], 'words' => ['nullable', 'string', 'max:300'],
        ], ['born.*' => 'Type the birth date that the patient says.', 'way.*' => 'Choose how you know who it is.', 'part.*' => 'Let the patient say which part, and which side.', 'answers.*' => 'Ask this too.']);
        /** @var array<string, string> $answers */
        $answers = $said['answers'] ?? [];
        $end = $book->check($this->one($request), ['born' => $said['born'], 'way' => $said['way'], 'part' => true, 'answers' => $answers, 'words' => str($said['words'] ?? '')->squish()->toString()], $this->me($request));

        return back()->with('message', match ($end) {
            'ready' => $this->done('May go in', 'Nothing speaks against it.'),
            'stop' => ['kind' => 'stopped', 'title' => 'Stop. A doctor decides', 'text' => 'Let the patient sit down, not in the room of the machine. Below you see what to find out.'],
            default => ['kind' => 'stopped', 'title' => 'This is not the birth date in the file', 'text' => 'Make no picture. Ask again, or look at the ID.'],
        });
    }

    public function decide(Request $request, ImageBook $book): RedirectResponse
    {
        $this->here($request);
        abort_unless($this->me($request)->may(Ability::DecideImages) || $this->me($request)->may(Ability::TakeImages), 403);
        $said = $request->validate(['go' => ['required', 'boolean'], 'words' => ['required', 'string', 'min:5', 'max:300'], 'phone' => ['nullable', 'string', 'min:3', 'max:80']], ['go.*' => 'Go on, or not?', 'words.*' => 'Write why, in a few words.', 'phone.*' => 'Write the name of the doctor.']);
        $book->decide($this->one($request), ['go' => $request->boolean('go'), 'words' => str($said['words'])->squish()->toString(), 'phone' => str($said['phone'] ?? '')->squish()->toString()], $this->me($request));

        return back()->with('message', $request->boolean('go') ? $this->done('It goes on', 'The reason stands in the history.') : $this->done('No picture is made', 'Tell the patient what happens in place of it.'));
    }

    public function finish(Request $request, ImageBook $book): RedirectResponse
    {
        $this->open($request, Ability::TakeImages);
        $number = ['nullable', 'numeric', 'gt:0', 'max:1000000'];
        $said = $request->validate([
            'exposures' => ['nullable', 'integer', 'min:1', 'max:200'], 'repeats' => ['required', 'integer', 'min:0', 'max:50'], 'why' => ['nullable', 'string', 'max:8'], 'dose' => ['nullable', 'array'], 'dose.dap' => $number, 'dose.ctdi' => $number, 'dose.dlp' => $number, 'dose.agd' => $number, 'dose.minutes' => $number, 'none' => ['boolean'],
            'held' => ['required', Rule::in(['nobody', 'family', 'staff'])], 'holder' => ['nullable', 'string', 'max:80'], 'holderFits' => ['boolean'], 'door' => ['boolean'], 'note' => ['nullable', 'string', 'max:300'], 'sure' => ['boolean'],
        ], ['exposures.*' => 'How many pictures were taken?', 'repeats.*' => 'How many were made again? None is 0.', 'dose.*' => 'Type a number as it stands on the machine.', 'held.*' => 'Did somebody hold the patient?']);
        $dose = array_map(floatval(...), array_filter((array) ($said['dose'] ?? []), fn (mixed $v): bool => $v !== null && $v !== ''));
        $odd = $book->finish($this->one($request), [
            'exposures' => (int) ($said['exposures'] ?? 1), 'repeats' => (int) $said['repeats'], 'why' => $said['why'] ?? '', 'dose' => $dose, 'none' => $request->boolean('none'), 'held' => $said['held'], 'holder' => str($said['holder'] ?? '')->squish()->toString(),
            'holderFits' => $request->boolean('holderFits'), 'door' => $request->boolean('door'), 'note' => str($said['note'] ?? '')->squish()->toString(), 'sure' => $request->boolean('sure'),
        ], $this->me($request));

        return $odd === [] ? back()->with('message', $this->done('Written down', 'The register is up to date too.')) : back()->with('doubts', $odd)->with('message', ['kind' => 'stopped', 'title' => 'Look again', 'text' => 'Nothing is saved yet.']);
    }

    public function off(Request $request, ImageBook $book): RedirectResponse
    {
        $this->here($request);
        abort_unless($this->me($request)->may(Ability::PlanImages) || $this->me($request)->may(Ability::OrderImages), 403);
        $book->off($this->one($request), str($request->validate(['why' => ['required', 'string', 'min:3', 'max:200']], ['why.*' => 'Write why.'])['why'])->squish()->toString(), $this->me($request));

        return back()->with('message', $this->done('Not made', 'The time is free again.'));
    }

    public function upload(Request $request, ImageBook $book): RedirectResponse
    {
        $this->open($request, Ability::TakeImages);
        $request->validate(['file' => ['required', 'file', 'max:20480'], 'sure' => ['boolean']], ['file.max' => 'This file is larger than 20 MB. A whole CT belongs into the picture archive.', 'file.*' => 'The file did not arrive. Choose it again.']);
        $file = $request->file('file');
        $doubts = $book->addFile($this->one($request), (string) $file?->getContent(), $request->boolean('sure'), $this->me($request));

        return $doubts === [] ? back()->with('message', $this->done('The picture is here', 'It is locked. Doctors of this centre can look at it.')) : back()->with('doubts', $doubts)->with('message', ['kind' => 'stopped', 'title' => 'Is this the right patient?', 'text' => 'The file is not saved yet. Look below.']);
    }

    public function picture(Request $request, ImageBook $book): Download
    {
        return $this->file($request, $book, 'picture');
    }

    public function whole(Request $request, ImageBook $book): Download
    {
        return $this->file($request, $book, 'whole');
    }

    /** @param  'picture'|'whole'  $what */
    private function file(Request $request, ImageBook $book, string $what): Download
    {
        $this->here($request);
        $me = $this->me($request);
        abort_unless($me->may(Ability::TakeImages) || $me->may(Ability::OrderImages) || $me->may(Ability::DecideImages), 403);
        $order = $this->one($request);
        $bytes = $book->read($order, $this->named($request, 'file'), $what, $me);

        return response($bytes, 200, ['Content-Type' => $what === 'whole' ? 'application/dicom' : 'image/jpeg', 'Content-Disposition' => $what === 'whole' ? 'attachment; filename="picture-'.$order->number.'.dcm"' : 'inline', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function hide(Request $request, ImageBook $book): RedirectResponse
    {
        $this->open($request, Ability::TakeImages);
        $book->hide($this->one($request), $this->named($request, 'file'), str($request->validate(['why' => ['required', 'string', 'min:3', 'max:200']], ['why.*' => 'Write why.'])['why'])->squish()->toString(), $this->me($request));

        return back()->with('message', $this->done('Put away', 'Nobody sees it any more. It is not deleted.'));
    }

    public function setup(Request $request, ImageReport $report): Response
    {
        $this->open($request, Ability::SetUpImages);

        return Inertia::render('centre/ImagingSetup', [...$this->frame($request), 'page' => $report->setUp($this->me($request))]);
    }

    public function machine(Request $request, ImageSetup $setup, ImageRules $rules): RedirectResponse
    {
        $this->open($request, Ability::SetUpImages);
        $said = $request->validate([
            'id' => ['nullable', 'uuid'], 'name' => ['required', 'string', 'min:2', 'max:80'], 'kind' => ['required', Rule::in(array_keys($rules->kinds))], 'place' => ['nullable', 'string', 'max:80'], 'dapUnit' => ['nullable', Rule::in(array_keys($rules->units))],
            'from' => ['required', 'date_format:H:i'], 'until' => ['required', 'date_format:H:i'], 'licence' => ['nullable', 'string', 'max:40'], 'licenceUntil' => ['nullable', 'date_format:Y-m-d'], 'active' => ['boolean'],
        ], ['name.*' => 'Give it a name, for example X-ray room 1.', 'kind.*' => 'Choose what it is.', 'from.*' => 'From when?', 'until.*' => 'Until when?', 'licenceUntil.*' => 'Choose a day.']);
        $setup->machine(isset($said['id']) ? ImageMachine::query()->findOrFail((string) $said['id']) : null, [
            'name' => str($said['name'])->squish()->toString(), 'kind' => $said['kind'], 'place' => str($said['place'] ?? '')->squish()->toString(), 'dap_unit' => $said['dapUnit'] ?? 'mGy·cm²', 'from' => $said['from'], 'until' => $said['until'], 'licence' => trim($said['licence'] ?? ''), 'licence_until' => $said['licenceUntil'] ?? null, 'active' => $request->boolean('active', true),
        ], $this->me($request));

        return back()->with('message', $this->done('Saved', 'The machine is on the list.'));
    }

    public function exam(Request $request, ImageSetup $setup, ImageRules $rules): RedirectResponse
    {
        $this->open($request, Ability::SetUpImages);
        $said = $request->validate([
            'id' => ['nullable', 'uuid'], 'name' => ['required', 'string', 'min:2', 'max:80'], 'kind' => ['required', Rule::in(array_keys($rules->kinds))], 'minutes' => ['required', 'integer', 'min:5', 'max:240'], 'prepare' => ['nullable', 'string', 'max:300'], 'sided' => ['boolean'], 'womb' => ['boolean'],
            'asks' => ['nullable', 'array', 'max:6'], 'asks.*' => ['string', 'min:5', 'max:160'], 'level' => ['nullable', 'numeric', 'gt:0', 'max:100000000'], 'levelFrom' => ['nullable', 'string', 'max:160'], 'active' => ['boolean'],
        ], ['name.*' => 'Type the name, for example Chest.', 'kind.*' => 'Choose the machine.', 'minutes.*' => 'From 5 to 240 minutes.', 'asks.*' => 'Write whole questions, each on a line. Not more than 6.', 'level.*' => 'Type a number.']);
        $setup->exam(isset($said['id']) ? ImageExam::query()->findOrFail((string) $said['id']) : null, [
            'name' => str($said['name'])->squish()->toString(), 'kind' => $said['kind'], 'minutes' => (int) $said['minutes'], 'prepare' => str($said['prepare'] ?? '')->squish()->toString(), 'sided' => $request->boolean('sided'), 'womb' => $request->boolean('womb'),
            'asks' => array_values(array_map(fn (string $a): string => str($a)->squish()->toString(), $said['asks'] ?? [])), 'level' => isset($said['level']) ? (float) $said['level'] : null, 'level_from' => str($said['levelFrom'] ?? '')->squish()->toString(), 'active' => $request->boolean('active', true),
        ], $this->me($request));

        return back()->with('message', $this->done('Saved', 'It counts for new orders. Old orders stay as they were.'));
    }

    public function accept(Request $request, ImageSetup $setup): RedirectResponse
    {
        $this->open($request, Ability::SetUpImages);
        $said = $request->validate(['mark' => ['required', 'string', 'size:64'], 'registration' => ['required', 'string', 'regex:/'.Country::here()->offices['council']['pattern'].'/'], 'read' => ['accepted']], ['registration.*' => 'Type your number at the '.Country::here()->offices['council']['name'].', for example '.Country::here()->offices['council']['example'].'.', 'read.*' => 'Tick that you have read each one.']);
        $setup->accept($said['mark'], strtoupper($said['registration']), $this->me($request));

        return back()->with('message', $this->done('Thank you', 'From now on these questions are asked before each picture.'));
    }

    public function register(Request $request, ImageReport $report): Response
    {
        $this->open($request, Ability::SeeImageRegister);

        return Inertia::render('centre/ImagingRegister', [...$this->frame($request), 'register' => $report->register($this->centre($request), $request->string('month')->limit(7, '')->toString())]);
    }

    public function table(Request $request, ImageReport $report): Download
    {
        $this->open($request, Ability::SeeImageRegister);

        $month = $request->validate(['month' => ['required', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/']])['month'];
        // A file with names leaves the program: that stands in the log.
        app(ActivityLog::class)->centre($this->me($request), 'imaging.table', ['month' => $month]);

        return $report->csv($this->centre($request), $month);
    }

    private function who(Request $request): Patient
    {
        return Patient::query()->findOrFail($this->named($request, 'patient'));
    }

    private function one(Request $request): ImageOrder
    {
        return ImageOrder::query()->with(['patient', 'exam', 'machine'])->findOrFail($this->named($request, 'image'));
    }

    private function open(Request $request, Ability $ability): void
    {
        $this->here($request);
        $this->allow($request, $ability);
    }

    private function here(Request $request): void
    {
        abort_unless($this->me($request)->may(Ability::SeeImages) || $this->me($request)->may(Ability::SetUpImages), 403);
        abort_unless(app(Updates::class)->has(ImageBook::UPDATE, $this->centre($request)), 404);
    }
}
