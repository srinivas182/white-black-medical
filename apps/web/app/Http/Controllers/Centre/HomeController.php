<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Centres\CentreHome;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class HomeController extends CentreController
{
    public function __invoke(Request $request, CentreHome $home): Response
    {
        return Inertia::render('centre/Home', [...$this->frame($request), ...$home->numbers($this->me($request), $this->centre($request))]);
    }
}
