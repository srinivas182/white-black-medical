<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Booking\DoorCode;
use App\Country\Country;
use App\Http\Controllers\Controller;
use App\Http\Middleware\KnowThePerson;
use App\Http\Requests\OwnRecordRequest;
use App\Http\Requests\PaperRequest;
use App\Identity\FrontDoor;
use App\Passport\OwnRecords;
use App\Passport\Papers;
use App\Passport\Passport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** The health passport for the patient app. Each step answers with the whole page of the person. */
final class PassportController extends Controller
{
    public function __construct(private readonly Passport $passport, private readonly OwnRecords $records, private readonly Papers $papers) {}

    public function door(Request $request, FrontDoor $door): JsonResponse
    {
        $account = $this->account($request);

        return response()->json(['open' => ! $door->hasLock($account) || KnowThePerson::isOpen($request, $account), 'own' => $door->asksForOwn($account)]);
    }

    public function open(Request $request, FrontDoor $door): JsonResponse
    {
        $date = $request->validate(['birth_date' => ['required', 'date_format:Y-m-d']], ['birth_date.*' => 'Type the day, month and year.'])['birth_date'];
        $door->open($this->account($request), $date);
        KnowThePerson::markOpen($request, $this->account($request));

        return response()->json(['open' => true, 'own' => true]);
    }

    public function code(Request $request, DoorCode $door): JsonResponse
    {
        $code = $request->validate(['code' => ['required', 'string', 'max:20']], ['code.*' => 'Type the 8 numbers from the desk.'])['code'];
        DB::transaction(fn () => $door->open($this->account($request), $code));
        KnowThePerson::markOpen($request, $this->account($request));

        return response()->json(['open' => true, 'own' => true]);
    }

    public function index(Request $request): JsonResponse
    {
        $who = $request->validate(['who' => ['nullable', 'uuid']])['who'] ?? null;

        return response()->json($this->passport->page($this->account($request), $who));
    }

    public function store(OwnRecordRequest $request): JsonResponse
    {
        $this->records->add($this->account($request), $request->string('who')->toString(), $request->string('kind')->toString(), $request->details());

        return $this->index($request);
    }

    public function stop(Request $request, string $record): JsonResponse
    {
        $this->records->stop($this->account($request), $record, (bool) $request->validate(['stopped' => ['required', 'boolean']])['stopped'], now(Country::zone())->toDateString());

        return $this->index($request);
    }

    public function destroy(Request $request, string $record): JsonResponse
    {
        $this->records->remove($this->account($request), $record);

        return $this->index($request);
    }

    public function paper(PaperRequest $request): JsonResponse
    {
        $this->papers->add($this->account($request), $request->string('who')->toString(), $request->string('kind')->toString(), $request->string('title')->squish()->toString(), $request->string('day')->toString(), $request->picture());

        return $this->index($request);
    }

    /** Inside the answer, so the app needs no second way to prove who it is. */
    public function picture(Request $request, string $paper): JsonResponse
    {
        return response()->json(['picture' => 'data:image/jpeg;base64,'.base64_encode($this->papers->picture($this->account($request), $paper))])->header('Cache-Control', 'no-store, private');
    }

    public function removePaper(Request $request, string $paper): JsonResponse
    {
        $this->papers->remove($this->account($request), $paper);

        return $this->index($request);
    }
}
