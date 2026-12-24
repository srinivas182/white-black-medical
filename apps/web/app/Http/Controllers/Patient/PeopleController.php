<?php

declare(strict_types=1);

namespace App\Http\Controllers\Patient;

use App\Http\Controllers\Controller;
use App\Http\Requests\PersonRequest;
use App\Identity\Family;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class PeopleController extends Controller
{
    public function index(Request $request, Family $family): Response
    {
        return Inertia::render('Me', ['people' => $family->list($this->account($request))]);
    }

    public function store(PersonRequest $request, Family $family): RedirectResponse
    {
        $person = $family->add($this->account($request), $request->person());

        return to_route('me')->with('message', $this->done("{$person->first_name} is added", 'You can add another person at any time.'));
    }
}
