<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\Bills\BillSettings;
use App\Http\Requests\LookRequest;
use App\Look\Looks;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Logo, name and colour of a centre. */
final class LookController extends CentreController
{
    public function index(Request $request, Looks $looks): Response
    {
        $this->allow($request, Ability::SetLook);
        $look = $looks->of($this->centre($request));

        return Inertia::render('centre/Look', [
            ...$this->frame($request), 'own' => ['registered' => $look->registered, 'name' => $look->ownName, 'messageName' => $look->ownMessageName],
            'tellsTooMuch' => $looks->tellsTooMuch($look), 'address' => BillSettings::current()->address,
        ]);
    }

    public function update(LookRequest $request, Looks $looks): RedirectResponse
    {
        $this->allow($request, Ability::SetLook);
        $looks->save($this->centre($request), $request->text('name'), $request->text('message_name'), $request->text('colour'), $this->me($request));

        return to_route('centre.look')->with('message', $this->done('Your look is saved', 'Patients see it from now on.'));
    }

    public function logo(Request $request, Looks $looks): RedirectResponse
    {
        $this->allow($request, Ability::SetLook);
        $request->validate(['logo' => ['required', 'file', 'max:2048']], ['logo.*' => 'Choose a picture of at most 2 MB.']);
        $looks->saveLogo($this->centre($request), (string) $request->file('logo')?->getContent(), $this->me($request));

        return to_route('centre.look')->with('message', $this->done('Your logo is there', 'It stands on the payment page, papers and screens now.'));
    }

    public function removeLogo(Request $request, Looks $looks): RedirectResponse
    {
        $this->allow($request, Ability::SetLook);
        $looks->removeLogo($this->centre($request), $this->me($request));

        return to_route('centre.look')->with('message', $this->done('The logo is taken off', 'Your name stands there alone.'));
    }
}
