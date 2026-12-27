<?php

declare(strict_types=1);

namespace App\Http\Controllers\Hq;

use App\Access\HqAbility;
use App\Exchange\ExchangeReport;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** At which centres other systems read, and if it works. HQ never sees who, what or which patient. */
final class ExchangeController extends HqController
{
    public function __invoke(Request $request): Response
    {
        $this->allow($request, HqAbility::KeepRunning);

        return Inertia::render('hq/Exchange', [...$this->frame($request), 'page' => app(ExchangeReport::class)->forHq()]);
    }
}
