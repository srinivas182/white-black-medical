<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Identity\Account;
use App\Support\HelpRequest;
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
            'message' => fn () => $request->session()->get('message'),
        ];
    }
}
