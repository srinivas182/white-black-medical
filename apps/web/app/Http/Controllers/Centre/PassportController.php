<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Sharing\SharedDoor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Asks for the passport of a patient, and opens it with the code. Reading it: SharedPassportController. */
final class PassportController extends CentreController
{
    use OpensPassports;

    public function ask(Request $request, string $patient, SharedDoor $door): RedirectResponse
    {
        $this->askFor($request, $patient, $door);

        return to_route('shared.passport', $patient)->with('message', $this->done('The patient is asked', 'After a yes, the patient tells you a code of 8 numbers.'));
    }

    public function open(Request $request, string $patient, SharedDoor $door): RedirectResponse
    {
        $this->openWith($request, $patient, $door);

        return to_route('shared.passport', $patient)->with('message', $this->done('The passport is open', 'The patient sees your name.'));
    }
}
