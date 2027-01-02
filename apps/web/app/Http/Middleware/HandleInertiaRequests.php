<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Agents\Sharer;
use App\Country\Country;
use App\Identity\Account;
use App\Support\HelpRequest;
use App\Words\Languages;
use Illuminate\Http\Request;
use Inertia\Middleware;

final class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    /** @return array<string, mixed> */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            // Answers of HQ that this person has not read.
            'answers' => fn () => ($account = $request->user()) instanceof Account ? HelpRequest::query()->where(['account_id' => $account->id, 'unread' => true])->count() : 0,
            // On every page and paper then stands that it is not real.
            'practising' => fn () => $request->hasSession() && $request->session()->get('practice_of') !== null,
            // Money, days and numbers are written in the way of this country.
            'land' => Country::here()->code,
            // The language of the pages for patients.
            'words' => fn () => app(Languages::class)->forPage($request),
            // Everybody but HQ can tell others about us, from where they work.
            'sharing' => fn () => ($account = $request->user()) instanceof Account && app(Sharer::class)->may($account),
            'message' => fn () => $request->session()->get('message'),
        ];
    }
}
