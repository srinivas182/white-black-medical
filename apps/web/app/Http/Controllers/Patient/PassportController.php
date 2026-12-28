<?php

declare(strict_types=1);

namespace App\Http\Controllers\Patient;

use App\Country\Country;
use App\Http\Controllers\Controller;
use App\Http\Requests\OwnRecordRequest;
use App\Http\Requests\PaperRequest;
use App\Passport\OwnRecords;
use App\Passport\Papers;
use App\Passport\Passport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as PictureResponse;

/** The health passport of the family, on the website. */
final class PassportController extends Controller
{
    public function index(Request $request, Passport $passport): Response
    {
        $who = $request->validate(['who' => ['nullable', 'uuid']])['who'] ?? null;

        return Inertia::render('me/Passport', $passport->page($this->account($request), $who));
    }

    public function store(OwnRecordRequest $request, OwnRecords $records): RedirectResponse
    {
        $records->add($this->account($request), $request->string('who')->toString(), $request->string('kind')->toString(), $request->details());

        return $this->back($request)->with('message', $this->done('Written down', 'Only you see it. Show it to your doctor.'));
    }

    public function stop(Request $request, string $record, OwnRecords $records): RedirectResponse
    {
        $stopped = (bool) $request->validate(['stopped' => ['required', 'boolean']])['stopped'];
        $records->stop($this->account($request), $record, $stopped, now(Country::zone())->toDateString());

        return $this->back($request)->with('message', $stopped ? $this->done('Marked as stopped', 'Did no doctor tell you to stop? Ask one, or a pharmacist.') : $this->done('Back on the list', 'It counts as taken now.'));
    }

    public function destroy(Request $request, string $record, OwnRecords $records): RedirectResponse
    {
        $records->remove($this->account($request), $record);

        return $this->back($request)->with('message', $this->done('Deleted', 'It is gone for good.'));
    }

    public function paper(PaperRequest $request, Papers $papers): RedirectResponse
    {
        $papers->add($this->account($request), $request->string('who')->toString(), $request->string('kind')->toString(), $request->string('title')->squish()->toString(), $request->string('day')->toString(), $request->picture());

        return $this->back($request)->with('message', $this->done('Your paper is safe', 'Locked, and only for you. Keep the real paper too.'));
    }

    public function picture(Request $request, string $paper, Papers $papers): PictureResponse
    {
        return response($papers->picture($this->account($request), $paper), 200, ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'no-store, private', 'Content-Disposition' => 'inline; filename="paper.jpg"']);
    }

    public function removePaper(Request $request, string $paper, Papers $papers): RedirectResponse
    {
        $papers->remove($this->account($request), $paper);

        return $this->back($request)->with('message', $this->done('Deleted', 'The photo is gone for good.'));
    }

    private function back(Request $request): RedirectResponse
    {
        return to_route('me.passport', array_filter(['who' => $request->string('who')->toString()]));
    }
}
