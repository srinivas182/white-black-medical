<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\Care\CareBook;
use App\Care\CareReport;
use App\Country\Country;
use App\Http\Requests\TreatmentRequest;
use App\Http\Requests\VitalsRequest;
use App\Http\Requests\WalkInRequest;
use App\Patients\Patient;
use App\Queue\Place;
use App\Queue\WaitingRoom;
use App\Refusal;
use App\Shelf\ShelfBook;
use App\Shelf\ShelfReport;
use App\Updates\Updates;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Vitals and treatment. Only for people who give care, never for the desk. */
final class CareController extends CentreController
{
    public function index(Request $request, string $patient, CareReport $report): Response
    {
        $this->allow($request, Ability::GiveCare);

        return Inertia::render('centre/Care', [...$this->frame($request), ...$report->page(Patient::query()->findOrFail($patient), $this->centre($request), $this->me($request)), 'onShelf' => $this->hasShelf($request) ? app(ShelfReport::class)->toUse($this->centre($request), $this->me($request)) : null]);
    }

    public function measure(VitalsRequest $request, string $patient, CareBook $book): RedirectResponse
    {
        $this->allow($request, Ability::GiveCare);
        $country = Country::of($this->centre($request)->country);
        $found = Patient::query()->findOrFail($patient);
        $book->measure($found, $request->values(), $request->string('note')->trim()->toString(), $request->takenAt($country), $request->string('key')->toString(), $country, $this->me($request));

        return to_route('centre.care', $found->id)->with('message', $this->done('Saved', 'With your name and the time.'));
    }

    public function correct(VitalsRequest $request, string $patient, string $set, CareBook $book): RedirectResponse
    {
        $this->allow($request, Ability::GiveCare);
        $found = Patient::query()->findOrFail($patient);
        $book->correct($set, $found, $request->values(), $request->string('note')->trim()->toString(), $request->string('why')->squish()->toString(), $request->string('key')->toString(), $this->me($request));

        return to_route('centre.care', $found->id)->with('message', $this->done($request->values() === [] ? 'Taken out' : 'Corrected', 'The old line stays, crossed out.'));
    }

    public function treat(TreatmentRequest $request, string $patient, CareBook $book): RedirectResponse
    {
        $this->allow($request, Ability::GiveCare);
        $found = Patient::query()->findOrFail($patient);
        $request->used() !== [] && ! $this->hasShelf($request) && throw new Refusal('The shelf is closed. Type by hand what you used.');
        $words = $book->treat($found, $request->service(), $request->string('what')->squish()->toString(), $request->items(), $request->string('key')->toString(), Country::of($this->centre($request)->country), $this->me($request), $request->used());

        return to_route('centre.care', $found->id)->with('message', $this->done('Written down', $words));
    }

    public function undo(Request $request, string $patient, string $treatment, CareBook $book): RedirectResponse
    {
        $this->allow($request, Ability::GiveCare);
        $why = $request->validate(['why' => ['required', 'string', 'min:3', 'max:200']], ['why.*' => 'Say in a few words what was wrong.'])['why'];
        $found = Patient::query()->findOrFail($patient);
        $book->undo($treatment, $found, str((string) $why)->squish()->toString(), $this->me($request));

        return to_route('centre.care', $found->id)->with('message', $this->done('Taken back', 'The old line stays, crossed out.'));
    }

    private function hasShelf(Request $request): bool
    {
        return $this->me($request)->may(Ability::SeeShelf) && app(Updates::class)->has(ShelfBook::UPDATE, $this->centre($request));
    }

    /** The nurse decides how urgent it is, next to the values. */
    public function urgency(WalkInRequest $request, string $patient, CareBook $book, WaitingRoom $room): RedirectResponse
    {
        $this->allow($request, Ability::GiveCare);
        $this->allow($request, Ability::SeeQueue);
        $found = Patient::query()->findOrFail($patient);
        $visit = $book->visitNow($found, Country::of($this->centre($request)->country));
        $room->urgent(Place::query()->where('visit_id', $visit?->id)->firstOrFail(), $request->urgency(), $request->because(), $this->me($request));

        return to_route('centre.care', $found->id)->with('message', $this->done('The queue is changed', 'Your reason stands next to the name.'));
    }
}
