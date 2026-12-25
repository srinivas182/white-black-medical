<?php

declare(strict_types=1);

namespace App\Http\Controllers\Patient;

use App\Http\Controllers\Controller;
use App\VisitPackages\MyPackages;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Visits paid ahead, for the family. The money goes to the centre. */
final class PackagesController extends Controller
{
    public function index(Request $request, MyPackages $packages): Response
    {
        return Inertia::render('me/Packages', $packages->all($this->account($request)));
    }

    public function list(Request $request, MyPackages $packages): JsonResponse
    {
        return response()->json($packages->all($this->account($request)))->header('Cache-Control', 'no-store, private');
    }

    public function buy(Request $request, string $link, string $offer, MyPackages $packages): RedirectResponse
    {
        $page = $packages->buy($this->account($request), $link, $offer, ...$this->read($request));

        return $page !== null ? redirect($page) : to_route('me.packages')->with('message', $this->done('It is waiting for you', 'Pay at the desk of the centre. Then you can use the visits.'));
    }

    public function buyInApp(Request $request, string $link, string $offer, MyPackages $packages): JsonResponse
    {
        return response()->json(['page' => $packages->buy($this->account($request), $link, $offer, ...$this->read($request))]);
    }

    public function pay(Request $request, string $link, string $package, MyPackages $packages): RedirectResponse
    {
        $page = $packages->pay($this->account($request), $link, $package);

        return $page !== null ? redirect($page) : to_route('me.packages')->with('message', $this->done('Pay at the desk', 'This centre takes no online payment.'));
    }

    public function payInApp(Request $request, string $link, string $package, MyPackages $packages): JsonResponse
    {
        return response()->json(['page' => $packages->pay($this->account($request), $link, $package)]);
    }

    public function back(Request $request, string $link, string $package, MyPackages $packages): RedirectResponse
    {
        $packages->askBack($this->account($request), $link, $package);

        return to_route('me.packages')->with('message', $this->done('The centre knows', 'It gives you the money for the visits that are left. Ask there if you hear nothing in 5 working days.'));
    }

    public function backInApp(Request $request, string $link, string $package, MyPackages $packages): JsonResponse
    {
        $packages->askBack($this->account($request), $link, $package);

        return $this->list($request, $packages);
    }

    /** @return array{int, string} */
    private function read(Request $request): array
    {
        $data = $request->validate(['expected' => ['required', 'integer', 'min:1'], 'key' => ['required', 'uuid'], 'agree' => ['accepted']], ['agree.*' => 'Read the points and tap that you agree.']);

        return [(int) $data['expected'], $data['key']];
    }
}
