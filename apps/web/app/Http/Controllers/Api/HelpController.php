<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\Asker;
use App\Support\PatientAsker;
use Illuminate\Http\Request;

/** Help in the patient app. */
final class HelpController extends Controller
{
    use AnswersHelp;

    protected function asker(Request $request): Asker
    {
        return PatientAsker::of($this->account($request));
    }
}
