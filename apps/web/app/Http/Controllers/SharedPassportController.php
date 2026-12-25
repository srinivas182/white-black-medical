<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Sharing\SharedPassport;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * A centre reads a passport with the yes of the patient. These pages stand outside the centre:
 * App\Sharing\SharedPassport goes in, checks and writes it down, and comes out before it reads the story.
 * The service comes with each request: Laravel keeps controllers, and the service knows the open centre.
 */
final class SharedPassportController extends Controller
{
    public function show(Request $request, string $patient, SharedPassport $passport): Response
    {
        $page = $passport->page($request, $this->chosen($request), $patient);

        if (! is_array($page)) {
            return $page ?? $this->noPlace();
        }

        ['frame' => $frame] = $page;

        return Inertia::render('centre/Passport', [...(array) $frame, ...array_diff_key($page, ['frame' => 0])])->toResponse($request);
    }

    public function paper(Request $request, string $patient, string $paper, SharedPassport $passport): Response
    {
        $jpg = $passport->paper($request, $this->chosen($request), $patient, $paper);

        return is_string($jpg) ? response($jpg, 200, ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'no-store, private', 'Content-Disposition' => 'inline; filename="paper.jpg"']) : ($jpg ?? $this->noPlace());
    }

    /** The story of a patient for the doctor: the own centre, and what is shared. */
    public function story(Request $request, string $patient, SharedPassport $passport): Response
    {
        $page = $passport->story($request, $this->chosen($request), $patient);

        return is_array($page) ? Inertia::render('centre/Story', [...(array) $page['frame'], ...array_diff_key($page, ['frame' => 0])])->toResponse($request) : ($page ?? $this->noPlace());
    }

    public function storyInApp(Request $request, string $centre, string $patient, SharedPassport $passport): Response
    {
        $page = $passport->story($request, $centre, $patient);

        return is_array($page) ? response()->json(array_diff_key($page, ['frame' => 0])) : ($page ?? abort(404));
    }

    public function showInApp(Request $request, string $centre, string $patient, SharedPassport $passport): Response
    {
        $page = $passport->page($request, $centre, $patient);

        return is_array($page) ? response()->json(array_diff_key($page, ['frame' => 0])) : ($page ?? abort(404));
    }

    public function paperInApp(Request $request, string $centre, string $patient, string $paper, SharedPassport $passport): Response
    {
        $jpg = $passport->paper($request, $centre, $patient, $paper);

        return is_string($jpg) ? response()->json(['picture' => 'data:image/jpeg;base64,'.base64_encode($jpg)])->header('Cache-Control', 'no-store, private') : ($jpg ?? abort(404));
    }

    private function chosen(Request $request): ?string
    {
        $id = $request->session()->get('centre_id');

        return is_string($id) ? $id : null;
    }

    private function noPlace(): Response
    {
        return to_route('start')->with('message', ['kind' => 'stopped', 'title' => 'Choose where you work', 'text' => 'You have no open access there. Ask the owner if this is wrong.']);
    }
}
