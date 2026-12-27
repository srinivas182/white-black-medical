<?php

declare(strict_types=1);

namespace App\Http\Controllers\Patient;

use App\Employers\MyWork;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Papers for the employer. The worker reads first, and decides. For the website and for the app. */
final class WorkPapersController extends Controller
{
    public function index(Request $request): Response|JsonResponse
    {
        $page = app(MyWork::class)->page($this->account($request));

        return $request->is('api/*') ? response()->json($page) : Inertia::render('me/Work', ['page' => $page]);
    }

    public function yes(Request $request): RedirectResponse|JsonResponse
    {
        app(MyWork::class)->yes($this->account($request), $this->named($request, 'link'), $this->named($request, 'fitness'));

        return $this->back($request, 'Your employer can see it now', 'You can stop it here at any time.');
    }

    public function stop(Request $request): RedirectResponse|JsonResponse
    {
        app(MyWork::class)->stop($this->account($request), $this->named($request, 'link'), $this->named($request, 'fitness'));

        return $this->back($request, 'It is stopped', 'Your employer cannot open it any more. What they printed stays with them.');
    }

    private function back(Request $request, string $title, string $text): RedirectResponse|JsonResponse
    {
        return $request->is('api/*') ? response()->json(app(MyWork::class)->page($this->account($request))) : to_route('me.work')->with('message', $this->done($title, $text));
    }
}
