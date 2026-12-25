<?php

declare(strict_types=1);

namespace App\Shop;

use App\Buying\OrderRules;
use App\Messages\Messenger;
use App\Refusal;
use App\Safety\MoneyChanges;
use Illuminate\Support\Collection;

/** How centres pay a vendor. A new account needs a second person and a waiting time, the same rule as for centres. */
final readonly class VendorMoney
{
    public function __construct(private VendorLog $log, private Messenger $messenger, private OrderRules $rules) {}

    public function current(Vendor $vendor): ?VendorAccount
    {
        return VendorAccount::query()->where(['vendor_id' => $vendor->id, 'state' => 'agreed'])->where('starts_at', '<=', now())->orderByDesc('starts_at')->first();
    }

    /** On its way: it waits for a yes or for its time. */
    public function coming(Vendor $vendor): ?VendorAccount
    {
        return VendorAccount::query()->where('vendor_id', $vendor->id)->where(fn ($q) => $q->where('state', 'waiting')->orWhere(fn ($w) => $w->where('state', 'agreed')->where('starts_at', '>', now())))->latest()->first();
    }

    /** @return list<string> What a centre can choose today. Empty: nobody can buy from this vendor. */
    public function ways(Vendor $vendor): array
    {
        return $this->current($vendor) === null ? array_values(array_diff($vendor->pay_ways, $this->rules->byBank())) : $vendor->pay_ways;
    }

    /** @param  list<string>  $ways */
    public function saveWays(Vendor $vendor, array $ways, int $payDays, int $answerDays, VendorMember $by): void
    {
        if (array_intersect($ways, $this->rules->byBank()) !== [] && $this->current($vendor) === null) {
            throw new Refusal('Type your bank account first. Then centres can pay by bank transfer.');
        }

        $vendor->update(['pay_ways' => array_values(array_intersect($this->rules->ways(), $ways)), 'pay_days' => $payDays, 'answer_days' => $answerDays]);
        $this->log->add($vendor->id, $by, 'money.ways');
    }

    public function ask(Vendor $vendor, string $details, VendorMember $by): VendorAccount
    {
        Vendor::query()->lockForUpdate()->findOrFail($vendor->id);

        if ($this->coming($vendor) !== null) {
            throw new Refusal('A change is on its way already. Stop that one first.');
        }

        // No money goes anywhere yet, so the very first account starts at once.
        $first = ! VendorAccount::query()->where('vendor_id', $vendor->id)->whereNotNull('starts_at')->exists();
        $others = $this->admins($vendor)->reject(fn (VendorMember $m): bool => $m->id === $by->id);
        $account = VendorAccount::create(['vendor_id' => $vendor->id, 'details' => $details, 'state' => $first || $others->isEmpty() ? 'agreed' : 'waiting', 'asked_by' => $by->id, 'first' => $first, 'starts_at' => $first ? now() : ($others->isEmpty() ? now()->addHours(MoneyChanges::HOURS_ALONE) : null)]);
        $this->log->add($vendor->id, $by, $first ? 'money.first' : 'money.asked');

        if (! $first) {
            foreach ($this->admins($vendor) as $admin) {
                $this->messenger->fromHq('vendor_account', ['centre' => $vendor->name, 'link' => route('sign-in')], $admin->phone, "vendor:{$vendor->id}");
            }
        }

        return $account;
    }

    public function agree(Vendor $vendor, string $id, VendorMember $by): void
    {
        $account = $this->open($vendor, $id);

        if ($account->state !== 'waiting') {
            throw new Refusal('Somebody else has answered already.');
        }

        if ($account->asked_by === $by->id) {
            throw new Refusal('Another admin has to say yes to your change.');
        }

        $account->update(['state' => 'agreed', 'agreed_by' => $by->id, 'starts_at' => now()->addHours(MoneyChanges::HOURS)]);
        $this->log->add($vendor->id, $by, 'money.agreed');
    }

    public function stop(Vendor $vendor, string $id, VendorMember $by): void
    {
        $this->open($vendor, $id)->update(['state' => 'stopped', 'starts_at' => null]);
        $this->log->add($vendor->id, $by, 'money.stopped');
    }

    private function open(Vendor $vendor, string $id): VendorAccount
    {
        $account = VendorAccount::query()->where('vendor_id', $vendor->id)->lockForUpdate()->findOrFail($id);

        return $account->state === 'waiting' || ($account->state === 'agreed' && (bool) $account->starts_at?->isFuture()) ? $account : throw new Refusal('This change is finished already.');
    }

    /** @return Collection<int, VendorMember> */
    private function admins(Vendor $vendor): Collection
    {
        return $vendor->members()->where(['status' => 'active', 'role' => VendorMember::ADMIN])->get()->toBase();
    }
}
