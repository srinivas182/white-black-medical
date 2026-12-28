<?php

declare(strict_types=1);

namespace App\Http\Controllers\Hq;

use App\Access\HqAbility;
use App\Teaching\TeachReport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Which centres know how orders and results work, who helps there, and which answers fail. */
final class TeachingController extends HqController
{
    public function index(Request $request): Response
    {
        $this->allow($request, HqAbility::OpenCentres);

        return Inertia::render('hq/Teaching', [...$this->frame($request), 'page' => app(TeachReport::class)->page()]);
    }

    public function news(Request $request): RedirectResponse
    {
        $this->allow($request, HqAbility::OpenCentres);
        $data = $request->validate(['title' => ['required', 'string', 'min:5', 'max:80'], 'words' => ['required', 'string', 'min:10', 'max:600'], 'key' => ['required', 'uuid']], ['title.*' => 'Write what is new, 5 to 80 letters.', 'words.*' => 'Write 10 to 600 letters.']);
        app(TeachReport::class)->news(str($data['title'])->squish()->toString(), str($data['words'])->squish()->toString(), $data['key'], $this->me($request)->name);

        return back()->with('message', $this->done('The champions can read it', 'It stands on their page now.'));
    }
}
