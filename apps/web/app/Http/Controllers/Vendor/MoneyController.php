<?php

declare(strict_types=1);

namespace App\Http\Controllers\Vendor;

use App\Buying\OrderRules;
use App\Country\Country;
use App\Shop\VendorAccount;
use App\Shop\VendorMember;
use App\Shop\VendorMoney;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** How centres pay this vendor, straight into its own account. Admins only. */
final class MoneyController extends VendorController
{
    public function show(Request $request, VendorMoney $money): Response
    {
        $this->admin($request);
        $vendor = $this->vendor($request);
        $coming = $money->coming($vendor);
        $names = $vendor->members()->get()->mapWithKeys(fn (VendorMember $m): array => [$m->id => $m->name]);

        return Inertia::render('vendor/Money', [...$this->frame($request), 'ways' => $vendor->pay_ways, 'payDays' => $vendor->pay_days, 'answerDays' => $vendor->answer_days, 'account' => $money->current($vendor)?->details, 'coming' => $this->line($coming, $names->all(), $this->me($request))]);
    }

    public function ways(Request $request, VendorMoney $money, OrderRules $rules): RedirectResponse
    {
        $data = $request->validate(['ways' => ['required', 'array', 'min:1'], 'ways.*' => [Rule::in($rules->ways()), 'distinct'], 'pay_days' => ['required', 'integer', 'between:1,90'], 'answer_days' => ['required', 'integer', 'between:1,3']], ['ways.*' => 'Choose at least one way to pay.', 'pay_days.*' => 'Type a number of days from 1 to 90.', 'answer_days.*' => 'Choose 1, 2 or 3 days.']);

        return $this->step($request, 'Saved', 'It counts for new orders. Orders that are out stay as they are.', fn (VendorMember $me) => $money->saveWays($this->vendor($request), array_values($data['ways']), (int) $data['pay_days'], (int) $data['answer_days'], $me));
    }

    public function newAccount(Request $request, VendorMoney $money): RedirectResponse
    {
        $details = trim($request->validate(['details' => ['required', 'string', 'min:10', 'max:400', 'regex:/[0-9]{5}/']], ['details.*' => 'Type the bank, the name of the account and the number.'])['details']);
        $this->admin($request);
        $made = DB::transaction(fn (): VendorAccount => $money->ask($this->vendor($request), $details, $this->me($request)));

        return to_route('vendor.money')->with('message', $made->first ? $this->done('Your account is saved', 'Centres see it after you say yes to an order.') : $this->done('The change is on its way', $made->state === 'waiting' ? 'Another admin must say yes. It starts 24 hours after that.' : 'It starts in 72 hours, because nobody else can say yes.'));
    }

    public function agree(Request $request, string $account, VendorMoney $money): RedirectResponse
    {
        return $this->step($request, 'You said yes', 'The new account starts in 24 hours.', fn (VendorMember $me) => $money->agree($this->vendor($request), $account, $me));
    }

    public function stop(Request $request, string $account, VendorMoney $money): RedirectResponse
    {
        return $this->step($request, 'Stopped', 'The old account goes on.', fn (VendorMember $me) => $money->stop($this->vendor($request), $account, $me));
    }

    /** @param  Closure(VendorMember): void  $work */
    private function step(Request $request, string $title, string $text, Closure $work): RedirectResponse
    {
        $this->admin($request);
        DB::transaction(fn () => $work($this->me($request)));

        return to_route('vendor.money')->with('message', $this->done($title, $text));
    }

    /**
     * @param  array<string, string>  $names
     * @return ?array<string, mixed>
     */
    private function line(?VendorAccount $a, array $names, VendorMember $me): ?array
    {
        return $a === null ? null : ['id' => $a->id, 'details' => $a->details, 'asker' => $names[$a->asked_by] ?? '', 'starts' => $a->starts_at?->copy()->setTimezone(Country::zone())->format('D j M, H:i'), 'mayAgree' => $a->state === 'waiting' && $a->asked_by !== $me->id];
    }
}
