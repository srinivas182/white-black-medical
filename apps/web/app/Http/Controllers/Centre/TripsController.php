<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\Care\Measures;
use App\Scripts\ScriptCode;
use App\Trips\CardDoor;
use App\Trips\Trip;
use App\Trips\TripBook;
use App\Trips\TripDoor;
use App\Trips\TripReport;
use App\Trips\TripRules;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Emergency trips, for the website and for the care app. */
final class TripsController extends CentreController
{
    public function index(Request $request, TripReport $report): Response|JsonResponse
    {
        $this->open($request);

        return $request->is('api/*') ? $this->json(['pack' => $report->pack($this->centre($request), $this->me($request))])
            : Inertia::render('centre/Trips', [...$this->frame($request), 'board' => $report->board($this->centre($request), $this->me($request))]);
    }

    public function show(Request $request, TripReport $report): Response
    {
        $this->open($request);

        return Inertia::render('centre/Trip', [...$this->frame($request), 'trip' => $report->page($this->trip($request), $this->centre($request), $this->me($request)), 'code' => $request->session()->get('trip_code')]);
    }

    /** New taps, one or many. Works also when the function was taken back: a trip that has begun has to end well. */
    public function write(Request $request, TripBook $book, TripReport $report): RedirectResponse|JsonResponse
    {
        $this->allow($request, Ability::RideAlong);
        $said = $request->validate(['key' => ['required', 'uuid'], 'started' => ['required', 'date'], 'lines' => ['present', 'array', 'max:300'], 'lines.*.key' => ['required', 'uuid', 'distinct'], 'lines.*.at' => ['required', 'date'], 'lines.*.kind' => ['required', 'string'], 'lines.*.body' => ['present', 'array']]);
        Trip::query()->where('key', $said['key'])->exists() || $this->open($request);
        $done = $book->write($said['key'], Carbon::parse($said['started']), array_map(fn (array $l): array => ['key' => $l['key'], 'kind' => $l['kind'], 'body' => $this->body($l['kind'], $l['body']), 'at' => Carbon::parse($l['at'])], array_values($said['lines'])), $this->me($request));

        if ($request->is('api/*')) {
            return $this->json(['trip' => $report->page($done['trip'], $this->centre($request), $this->me($request)), 'refused' => $done['refused']]);
        }

        $back = to_route('centre.trip', $done['trip']->id);

        return $done['refused'] === [] ? $back : $back->with('message', ['kind' => 'stopped', 'title' => 'Not written down', 'text' => $done['refused'][0]['why']]);
    }

    public function card(Request $request, CardDoor $door, TripReport $report, TripRules $rules): RedirectResponse|JsonResponse
    {
        $this->open($request);
        $said = $request->validate(['code' => ['required', 'string', 'max:30'], 'reason' => ['required', Rule::in(array_keys($rules->reasons))]], ['code.*' => 'Type the 12 numbers of the card.', 'reason.*' => 'Say why you open it. The patient sees the reason.']);
        $trip = $this->trip($request);
        $door->open($trip, $said['code'], $said['reason'], $this->centre($request), $this->me($request));

        return $request->is('api/*') ? $this->json(['trip' => $report->page($trip, $this->centre($request), $this->me($request))])
            : to_route('centre.trip', $trip->id)->with('message', $this->done('The card is open', 'For one hour. The patient sees your name and the reason.'));
    }

    /** A code for somebody without an account here. */
    public function code(Request $request, TripDoor $door): RedirectResponse|JsonResponse
    {
        $this->allow($request, Ability::RideAlong);
        $trip = $this->trip($request);
        $address = $door->make($trip, $this->me($request));
        $code = ['address' => $address, 'picture' => 'data:image/svg+xml;base64,'.base64_encode(ScriptCode::draw($address))];

        return $request->is('api/*') ? $this->json(['code' => $code]) : to_route('centre.trip', $trip->id)->with('trip_code', $code);
    }

    public function take(Request $request, TripBook $book, TripReport $report): RedirectResponse
    {
        $this->allow($request, Ability::RideAlong);
        $said = $request->validate(['read' => ['required', 'integer', 'min:0']]);
        $trip = $this->trip($request);
        abort_unless($trip->to_us, 404);
        $me = $this->me($request);
        $book->take($trip->id, ['name' => $me->name, 'job' => implode(', ', array_map($this->roles->title(...), $me->roles)), 'place' => $report->page($trip, $this->centre($request), $me)['centre'], 'way' => 'here'], (int) $said['read'], $me);

        return to_route('centre.trip', $trip->id)->with('message', $this->done('You have taken over', 'The trip is closed. The crew sees your name.'));
    }

    public function file(Request $request, TripBook $book): RedirectResponse
    {
        $this->allow($request, Ability::RideAlong);
        $said = $request->validate(['number' => ['required', 'integer', 'min:1', 'max:999999999'], 'birth' => ['required', 'date_format:Y-m-d']], ['number.*' => 'Type the number of the file.', 'birth.*' => 'Type the birth date that stands in the file.']);
        $trip = $this->trip($request);
        $patient = $book->file($trip, (int) $said['number'], $said['birth'], $this->me($request));

        return to_route('centre.trip', $trip->id)->with('message', $this->done("It lies in the file of {$patient->first_name}", 'It stands in the story of this patient now.'));
    }

    /**
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     */
    private function body(string $kind, array $body): array
    {
        $rules = app(TripRules::class);
        $ways = [
            'tap' => ['tap' => ['required', Rule::in(array_keys($rules->taps))], 'words' => ['nullable', 'string', 'max:300', Rule::requiredIf(isset($rules->taps[is_string($body['tap'] ?? null) ? $body['tap'] : '']['ask']))]],
            'values' => ['values' => ['required', 'array', $this->values(...)]],
            'words' => ['words' => ['required', 'string', 'max:1000']],
            'card' => ['words' => ['required', 'string', 'max:3000']],
            'who' => ['name' => ['nullable', 'string', 'max:100'], 'age' => ['nullable', 'string', 'max:20'], 'sex' => ['required', Rule::in(array_keys($rules->sexes))]],
            'to' => ['here' => ['required', 'boolean'], 'minutes' => ['nullable', 'integer', 'min:0', 'max:600']],
            'undo' => ['key' => ['required', 'uuid']],
            'handed' => ['name' => ['required', 'string', 'min:2', 'max:100'], 'job' => ['required', 'string', 'min:2', 'max:100'], 'place' => ['required', 'string', 'min:2', 'max:150']],
            'end' => ['why' => ['required', Rule::in(array_keys($rules->ends))]],
        ];
        abort_unless(isset($ways[$kind]), 422);
        $said = Validator::make($body, $ways[$kind], ['words.*' => 'Write a few words.', 'name.*' => 'Type the name of the person who takes over.', 'job.*' => 'Type the work of this person, for example nurse.', 'place.*' => 'Type the name of the hospital or clinic.', 'values.required' => 'Type at least one number.'])->validate();

        return match ($kind) {
            'values' => ['values' => app(Measures::class)->read($this->only((array) $said['values']))['values']],
            'who' => ['name' => trim($said['name'] ?? ''), 'age' => trim($said['age'] ?? ''), 'sex' => $said['sex']],
            'to' => ['here' => filter_var($said['here'], FILTER_VALIDATE_BOOL), 'minutes' => isset($said['minutes']) ? (int) $said['minutes'] : null],
            'tap' => ['tap' => $said['tap'], 'words' => trim($said['words'] ?? '')],
            default => $said,
        };
    }

    /** @param  Closure(string): void  $fail */
    private function values(string $field, mixed $value, Closure $fail): void
    {
        $read = app(Measures::class)->read($this->only((array) $value));
        $read['errors'] !== [] && $fail(array_values($read['errors'])[0]);
        $read['errors'] === [] && $read['values'] === [] && $fail('Type at least one number.');
    }

    /**
     * @param  array<array-key, mixed>  $typed
     * @return array<array-key, mixed>
     */
    private function only(array $typed): array
    {
        return array_intersect_key($typed, array_flip([...app(TripRules::class)->measures, 'awake']));
    }

    private function trip(Request $request): Trip
    {
        return Trip::query()->findOrFail($this->named($request, 'trip'));
    }

    private function open(Request $request): void
    {
        $this->allow($request, Ability::RideAlong);
        abort_unless(app(TripBook::class)->on($this->centre($request)), 404);
    }

    /** @param  array<string, mixed>  $data */
    private function json(array $data): JsonResponse
    {
        return response()->json($data)->header('Cache-Control', 'no-store, private');
    }
}
