<?php

declare(strict_types=1);

namespace App\Http\Controllers\Patient;

use App\Http\Controllers\Controller;
use App\OwnPart\MyMoney;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Bills of a patient: what to pay, and where the claim is. Website and app. */
final class MoneyController extends Controller
{
    public function index(Request $request, MyMoney $mine): Response|JsonResponse
    {
        $page = $mine->page($this->account($request));

        return $request->is('api/*') ? $this->json(['mine' => $page]) : Inertia::render('me/Money', ['mine' => $page]);
    }

    public function show(Request $request, MyMoney $mine): Response|JsonResponse
    {
        $page = $mine->one($this->account($request), $this->named($request, 'link'), $this->named($request, 'bill'));

        return $request->is('api/*') ? $this->json(['page' => $page]) : Inertia::render('me/Bill', ['page' => $page]);
    }

    public function ask(Request $request, MyMoney $mine): RedirectResponse|JsonResponse
    {
        $said = $request->validate(['words' => ['required', 'string', 'min:2', 'max:500'], 'key' => ['required', 'uuid']], ['words.*' => 'Write your question, at most 500 letters.']);
        $mine->ask($this->account($request), $this->named($request, 'link'), $this->named($request, 'bill'), trim($said['words']), $said['key']);

        return $request->is('api/*') ? $this->json(['page' => $mine->one($this->account($request), $this->named($request, 'link'), $this->named($request, 'bill'))])
            : back()->with('message', $this->done('Your question is at the desk', 'The answer comes here, under the bill.'));
    }

    /** Yes or no to paying in parts. */
    public function plan(Request $request, MyMoney $mine): RedirectResponse|JsonResponse
    {
        $request->validate(['yes' => ['required', 'boolean']]);
        $yes = $request->boolean('yes');
        $mine->agree($this->account($request), $this->named($request, 'link'), $this->named($request, 'payplan'), $yes);

        return $request->is('api/*') ? $this->json(['mine' => $mine->page($this->account($request))])
            : back()->with('message', $yes ? $this->done('You pay in parts', 'It costs nothing extra. We remind you before each day.') : $this->done('Your no is written down', 'Call the centre if you want another plan.'));
    }

    /** Yes or no to papers about health for the medical aid. A no closes what was open. */
    public function papers(Request $request, MyMoney $mine): RedirectResponse|JsonResponse
    {
        $said = $request->validate(['ask' => ['required', 'uuid'], 'yes' => ['required', 'boolean']]);
        [$link, $bill] = [$this->named($request, 'link'), $this->named($request, 'bill')];
        $yes = $request->boolean('yes');
        $mine->papers($this->account($request), $link, $bill, $said['ask'], $yes);

        return $request->is('api/*') ? $this->json(['page' => $mine->one($this->account($request), $link, $bill)])
            : back()->with('message', $yes ? $this->done('Your yes is written down', 'You can stop it here at any time.') : $this->done('Your no is written down', 'The centre gives no papers about your health. If they were given already, the page is closed now.'));
    }

    /** Opens the page to pay on. The money goes straight to the centre. */
    public function pay(Request $request, MyMoney $mine): RedirectResponse|JsonResponse
    {
        $address = $mine->pay($this->account($request), $this->named($request, 'link'), $this->named($request, 'bill'));

        return $request->is('api/*') ? $this->json(['address' => $address]) : redirect()->to($address);
    }

    /** @param  array<string, mixed>  $data */
    private function json(array $data): JsonResponse
    {
        return response()->json($data)->header('Cache-Control', 'no-store, private');
    }
}
