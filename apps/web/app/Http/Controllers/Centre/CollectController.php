<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\Booking\BookingSettings;
use App\Collecting\CarryDesk;
use App\Collecting\CollectReport;
use App\Collecting\CollectRules;
use App\Collecting\OutsideResults;
use App\Collecting\PickupDesk;
use App\Country\Country;
use App\Lab\LabBag;
use App\Lab\LabRules;
use App\Lab\LabSample;
use App\Look\Looks;
use App\Patients\Patient;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Samples from outside: visits at a home, bags that change hands, and results on paper. Website and care app. */
final class CollectController extends CentreController
{
    public function index(Request $request): Response
    {
        $this->here($request);

        return Inertia::render('centre/Collect', [...$this->frame($request), 'board' => app(CollectReport::class)->board($this->centre($request), $this->me($request))]);
    }

    public function create(Request $request): Response
    {
        $this->open($request, Ability::PlanPickups);

        return Inertia::render('centre/CollectNew', [...$this->frame($request), 'form' => app(CollectReport::class)->form($this->patient($request), $this->centre($request))]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->open($request, Ability::PlanPickups);
        $said = $request->validate([...self::time(), 'key' => ['required', 'uuid'], 'address' => ['required', 'string', 'min:5', 'max:200'], 'careful' => ['nullable', 'string', 'max:200'], 'asked' => ['accepted'], 'tell' => ['boolean']], [...self::words(), 'address.*' => 'Write how to find the home.', 'careful.*' => 'Use at most 200 letters.', 'asked.*' => 'First ask if a visit at home is fine.']);
        $told = app(PickupDesk::class)->plan($this->patient($request), ['who' => $said['who'], 'day' => $said['day'], 'from' => $said['from'], 'until' => $said['until'], 'address' => $this->plain($said['address']), 'careful' => $this->plain($said['careful'] ?? ''), 'key' => $said['key']], $request->boolean('tell'), $this->centre($request), $this->me($request));

        return to_route('centre.collect')->with('message', $this->done('The visit is planned', $told ? 'The patient gets a message with day and time.' : 'No message was sent. Tell the patient yourself.'));
    }

    public function move(Request $request): RedirectResponse
    {
        $this->open($request, Ability::PlanPickups);
        $said = $request->validate([...self::time(), 'tell' => ['boolean']], self::words());
        $told = app(PickupDesk::class)->move($this->named($request, 'pickup'), ['who' => $said['who'], 'day' => $said['day'], 'from' => $said['from'], 'until' => $said['until']], $request->boolean('tell'), $this->centre($request), $this->me($request));

        return to_route('centre.collect')->with('message', $this->done('Changed', $told ? 'The patient gets a message with the new time.' : 'No message was sent. Tell the patient yourself.'));
    }

    public function off(Request $request): RedirectResponse
    {
        $this->open($request, Ability::PlanPickups);
        app(PickupDesk::class)->off($this->named($request, 'pickup'), $this->said($request, 'why', 'Say why in a few words.'), $this->me($request));

        return to_route('centre.collect')->with('message', $this->done('Cancelled', 'No message was sent. Tell the patient yourself.'));
    }

    /** Works also when the update was taken back: somebody stands at that door. */
    public function step(Request $request): RedirectResponse|JsonResponse
    {
        $this->allow($request, Ability::TakeSamples);
        $said = $request->validate(['to' => ['required', Rule::in(['way', 'door', 'done', 'away', 'no', 'cannot'])], 'why' => ['nullable', 'string', 'max:200']], ['why.*' => 'Use at most 200 letters.']);
        $desk = app(PickupDesk::class);
        $id = $this->named($request, 'pickup');
        $told = false;

        match ($said['to']) {
            'way' => $told = $desk->leave($id, $this->centre($request), $this->me($request)),
            'door' => $desk->arrive($id, $this->centre($request), $this->me($request)),
            default => $desk->end($id, $said['to'], $this->plain($said['why'] ?? ''), $this->me($request)),
        };

        if ($request->is('api/*')) {
            return $this->today($request);
        }

        return to_route('centre.collect')->with('message', match ($said['to']) {
            'way' => $this->done('Drive safely', $told ? 'The patient gets a message with your name.' : 'No message was sent. Call before you ring.'), 'door' => $this->done('You are at the door', 'Show your card. Then ask for name and birth date.'),
            'done' => $this->done('Done', 'Pack the tubes into a bag as soon as you can.'), default => $this->done('Written down', 'Somebody at the centre plans what happens now.'),
        });
    }

    /** For the care app. */
    public function today(Request $request): JsonResponse
    {
        $request->isMethod('post') ? $this->allow($request, Ability::TakeSamples) : $this->open($request, Ability::TakeSamples);

        return response()->json(['page' => app(CollectReport::class)->mineToday($this->centre($request), $this->me($request))])->header('Cache-Control', 'no-store, private');
    }

    public function hand(Request $request): RedirectResponse
    {
        $this->open($request, Ability::SeeSamples);
        $bag = $this->bag($request);
        $said = $request->validate([...self::warmth(), 'step' => ['required', Rule::in(['carry', 'lab'])], 'taker' => ['required', 'string', 'min:2', 'max:80']], ['taker.*' => 'Write who has it now.', ...self::warmthWords()]);
        app(CarryDesk::class)->hand($bag->id, $said['step'], '', $this->plain($said['taker']), self::degrees($said), $said['no_temp'] ?? null, $said['key'], $this->me($request));

        return to_route('centre.tests.bag', $bag->id)->with('message', $this->done('Written down', 'Two names, and the time.'));
    }

    public function decide(Request $request): RedirectResponse
    {
        $this->open($request, Ability::SeeSamples);
        abort_unless($this->me($request)->may(Ability::TakeSamples) || $this->me($request)->may(Ability::ReceiveSamples), 403);
        $bag = $this->bag($request);
        app(CarryDesk::class)->decide($bag->id, $this->said($request, 'words', 'Write who at the laboratory you asked, and the answer.'), $this->me($request));

        return to_route('centre.tests.bag', $bag->id)->with('message', $this->done('Written down', 'Is a tube no good any more? Then refuse it below, so it is taken again.'));
    }

    /** For the outside of the bag. No patient, no test. */
    public function label(Request $request): Response
    {
        $this->open($request, Ability::SeeSamples);
        $bag = $this->bag($request);
        abort_if($bag->carry === null, 404);
        $picture = (new Writer(new ImageRenderer(new RendererStyle(220, 1), new SvgImageBackEnd)))->writeString(route('carry.scan', $bag->carry));

        return Inertia::render('centre/CollectLabel', ['label' => ['id' => $bag->id, 'lab' => $bag->lab->name, 'labPhone' => $bag->lab->phone, 'keep' => $bag->keep, 'code' => $bag->carry, 'tubes' => LabSample::query()->where('bag_id', $bag->id)->count(), 'expected' => $bag->expected_at->copy()->setTimezone($this->country($request)->timezone)->format('Y-m-d H:i'), 'centre' => app(Looks::class)->of($this->centre($request))->name(), 'phone' => (string) BookingSettings::current()->phone], 'picture' => $picture, 'address' => route('carry')]);
    }

    public function limit(Request $request): RedirectResponse
    {
        $this->open($request, Ability::SetUpLab);
        $rules = app(CollectRules::class);
        $number = ['required', 'numeric', "between:{$rules->number('leastDegrees')},{$rules->number('mostDegrees')}"];
        $said = $request->validate(['lab' => ['required', 'uuid'], 'keep' => ['required', Rule::in(array_keys(app(LabRules::class)->keeps))], 'low' => $number, 'high' => $number, 'copied' => ['accepted']], ['lab.*' => 'Choose the laboratory.', 'keep.*' => 'Choose how it is kept.', 'low.*' => 'Type degrees, for example 2.', 'high.*' => 'Type degrees, for example 8.', 'copied.*' => 'Compare it with the handbook, then tick the box.']);
        app(CarryDesk::class)->limit($said['lab'], $said['keep'], (float) $said['low'], (float) $said['high'], $this->country($request), $this->me($request));

        return to_route('centre.collect')->with('message', $this->done('Saved', 'It counts from the next bag that somebody measures.'));
    }

    /** The result came on paper, a person has read it, and nobody types it. */
    public function onPaper(Request $request): RedirectResponse
    {
        $this->open($request, Ability::OrderTests);
        app(OutsideResults::class)->onPaper($this->named($request, 'work'), $this->said($request, 'words', 'Write what you did with it.'), $this->me($request));

        return to_route('centre.collect')->with('message', $this->done('Written down', 'It is off the list. The patient does not see this result in the app.'));
    }

    /** @return array<string, mixed> */
    public static function warmth(): array
    {
        $rules = app(CollectRules::class);

        return ['key' => ['required', 'uuid'], 'degrees' => ['nullable', 'required_without:no_temp', 'numeric', "between:{$rules->number('leastDegrees')},{$rules->number('mostDegrees')}"], 'no_temp' => ['nullable', Rule::in(array_keys($rules->noTemp))]];
    }

    /** @return array<string, string> */
    public static function warmthWords(): array
    {
        return ['degrees.*' => 'Type what the thermometer in the box shows, for example 4.5. Or say why there is no number.'];
    }

    /** @param  array<string, mixed>  $said */
    public static function degrees(array $said): ?float
    {
        return isset($said['degrees']) ? round((float) $said['degrees'], 1) : null;
    }

    /** @return array<string, mixed> */
    private static function time(): array
    {
        return ['who' => ['required', 'uuid'], 'day' => ['required', 'date_format:Y-m-d'], 'from' => ['required', 'date_format:H:i'], 'until' => ['required', 'date_format:H:i']];
    }

    /** @return array<string, string> */
    private static function words(): array
    {
        return ['who.*' => 'Choose who goes.', 'day.*' => 'Choose the day.', 'from.*' => 'Choose from when.', 'until.*' => 'Choose until when.'];
    }

    private function said(Request $request, string $name, string $words): string
    {
        return $this->plain((string) $request->validate([$name => ['required', 'string', 'min:3', 'max:200']], ["{$name}.*" => $words])[$name]);
    }

    private function plain(string $words): string
    {
        return str($words)->squish()->toString();
    }

    private function patient(Request $request): Patient
    {
        return Patient::query()->findOrFail($this->named($request, 'patient'));
    }

    private function bag(Request $request): LabBag
    {
        return LabBag::query()->with('lab')->findOrFail($this->named($request, 'bag'));
    }

    private function country(Request $request): Country
    {
        return Country::of($this->centre($request)->country);
    }

    private function here(Request $request): void
    {
        $me = $this->me($request);
        abort_unless($me->may(Ability::PlanPickups) || $me->may(Ability::SeeSamples) || $me->may(Ability::SetUpLab), 403);
        abort_unless(app(PickupDesk::class)->on($this->centre($request)), 404);
    }

    private function open(Request $request, Ability $ability): void
    {
        $this->allow($request, $ability);
        $this->here($request);
    }
}
