<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Centres\CentreHome;
use App\FirstWeeks\FirstWeeks;
use App\Teaching\TeachDesk;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class HomeController extends CentreController
{
    public function __invoke(Request $request, CentreHome $home, FirstWeeks $weeks): Response
    {
        return Inertia::render('centre/Home', [...$this->frame($request), ...$home->numbers($this->me($request), $this->centre($request)), 'weeks' => $weeks->card($this->centre($request), $this->me($request)), 'teach' => app(TeachDesk::class)->card($this->centre($request), $this->me($request))]);
    }
}
