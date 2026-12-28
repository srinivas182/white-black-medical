<?php

declare(strict_types=1);

namespace App\Http\Controllers\Vendor;

use App\Buying\OrderReturn;
use App\Buying\ReturnDesk;
use App\Buying\Returns;
use App\Country\Country;
use App\Delivery\CrewMember;
use App\Delivery\Proofs;
use App\Machines\MachineRules;
use App\Refusal;
use App\Service\ServiceDesk;
use App\Service\ServiceReport;
use App\Shop\VendorMember;
use App\Updates\Updates;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as File;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Goods that come back, for head office and the returns officer. */
final class ReturnsController extends VendorController
{
    public function index(Request $request, ServiceReport $report): Response
    {
        $this->open($request);

        return Inertia::render('vendor/Returns', [...$this->frame($request), ...$report->back($this->me($request))]);
    }

    public function answer(Request $request, Returns $returns): RedirectResponse
    {
        $data = $request->validate(['yes' => ['required', 'boolean'], 'words' => ['required', 'string', 'max:300', 'regex:/\p{L}/u']], ['words.*' => $request->boolean('yes') ? 'Say how it comes back. For example: we collect it on Tuesday.' : 'Say why not. The centre can read it.']);

        return $this->step($request, $request->boolean('yes') ? 'You take it back' : 'You said no', $request->boolean('yes') ? 'Now plan who fetches it.' : 'The centre can ask us to decide.', fn (OrderReturn $r, VendorMember $me) => $returns->answer($r, $request->boolean('yes'), trim($data['words']), $me));
    }

    public function plan(Request $request, ReturnDesk $desk): RedirectResponse
    {
        $today = now(Country::zone());
        $data = $request->validate(['who' => ['required', 'uuid'], 'day' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$today->toDateString(), 'before:'.$today->copy()->addYear()->toDateString()]], ['who.*' => 'Choose who goes there.', 'day.*' => 'Choose today or a later day.']);
        $who = CrewMember::query()->where('vendor_id', $this->vendor($request)->id)->findOrFail((string) $data['who']);

        return $this->step($request, 'Planned', "{$who->name} sees it in the delivery app. The centre gets a message.", fn (OrderReturn $r, VendorMember $me) => $desk->plan($r, $who, $data['day'], $me));
    }

    public function here(Request $request, ReturnDesk $desk): RedirectResponse
    {
        return $this->step($request, 'The goods are here', 'Look at them now.', fn (OrderReturn $r, VendorMember $me) => $desk->here($r, $me));
    }

    public function look(Request $request, ReturnDesk $desk, MachineRules $rules): RedirectResponse
    {
        $data = $request->validate(['found' => ['required', Rule::in($rules->keys('looks'))], 'words' => ['nullable', 'string', 'max:300'], 'to' => ['required', Rule::in($rules->keys('goesTo'))]], ['found.*' => 'Say what you found.', 'words.*' => 'Use at most 300 letters.', 'to.*' => 'Say where it goes.']);

        return $this->step($request, 'Written down', $data['found'] === 'not_as_said' ? 'The centre reads it, and can ask us to decide.' : 'Now the centre gets its money or new goods.', fn (OrderReturn $r, VendorMember $me) => $desk->look($r, $data['found'], trim($data['words'] ?? ''), $data['to'], $me));
    }

    /** Who looks at the goods does not say that money went out: that is the person with the bank. */
    public function settle(Request $request, Returns $returns): RedirectResponse
    {
        $note = trim($request->validate(['note' => ['nullable', 'string', 'max:40']], ['note.*' => 'Use at most 40 letters.'])['note'] ?? '');

        return $this->step($request, 'Good', 'The centre checks it now.', function (OrderReturn $r, VendorMember $me) use ($returns, $note): void {
            $r->wants === 'money' && $me->role === VendorMember::RETURNS && throw new Refusal('Somebody of head office sends the money and says it. New goods you can say yourself.');
            $returns->settle($r, $me, $note ?: null);
        });
    }

    public function photo(Request $request, Proofs $proofs): File
    {
        $return = $this->one($request);

        return DeliveriesController::picture($return->taken_photo ? $proofs->readAt(ReturnDesk::photo($return)) : null);
    }

    private function one(Request $request): OrderReturn
    {
        $this->head($request);

        return OrderReturn::query()->whereHas('order', fn ($q) => $q->where('vendor_id', $this->vendor($request)->id))->findOrFail($this->named($request, 'return'));
    }

    /** @param  Closure(OrderReturn, VendorMember): mixed  $work */
    private function step(Request $request, string $title, string $text, Closure $work): RedirectResponse
    {
        $this->open($request);
        DB::transaction(fn () => $work($this->one($request), $this->me($request)));

        return back()->with('message', $this->done($title, $text));
    }

    private function open(Request $request): void
    {
        $this->head($request);
        abort_unless(app(Updates::class)->has(ServiceDesk::UPDATE, $this->vendor($request)), 404);
    }
}
