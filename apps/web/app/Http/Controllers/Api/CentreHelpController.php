<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Access\Ability;
use App\Http\Controllers\Centre\CentreController as InsideCentre;
use App\Support\Asker;
use Illuminate\Http\Request;

/** Help in the care app. Letting HQ in is only on the website. */
final class CentreHelpController extends InsideCentre
{
    use AnswersHelp;

    protected function asker(Request $request): Asker
    {
        $me = $this->me($request);

        return new Asker('centre', $this->account($request), $me->name, centreId: $this->centre($request)->id, all: $me->may(Ability::LetHqIn));
    }
}
