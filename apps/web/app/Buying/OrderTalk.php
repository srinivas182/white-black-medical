<?php

declare(strict_types=1);

namespace App\Buying;

use App\Activity\ActivityLog;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Delivery\CrewMember;
use App\Messages\Messenger;
use App\Prices\Money;
use App\Shop\VendorLog;
use App\Shop\VendorMember;
use App\Tenancy\CentreContext;
use Illuminate\Support\Facades\DB;

/** Tells both sides of an order, and writes it down for both. No word about who asked inside the centre goes to the vendor. */
final readonly class OrderTalk
{
    public function __construct(private ActivityLog $log, private VendorLog $vendorLog, private Messenger $messenger, private CentreContext $context) {}

    /**
     * One step of an order: a line that both read, and a line in the own log of each side.
     *
     * @param  array<string, string>  $details
     */
    public function step(Order $order, StaffMember|VendorMember|CrewMember|string $by, string $action, string $text, array $details = []): void
    {
        $ofVendor = $by instanceof VendorMember || $by instanceof CrewMember;
        $details = ['number' => (string) $order->number, 'vendor' => $order->vendor->name, ...$details];
        DB::table('order_events')->insert(['order_id' => $order->id, 'side' => $by instanceof StaffMember ? 'centre' : ($ofVendor ? 'vendor' : 'hq'), 'text' => $text, 'created_at' => now()]);
        $this->context->run($order->for_centre_id, fn () => $by instanceof StaffMember ? $this->log->centre($by, "order.{$action}", $details) : $this->log->centre(null, "order.{$action}", $details, $ofVendor ? $order->vendor->name : $by));
        $this->vendorLog->add($order->vendor_id, $ofVendor ? $by : null, "order.{$action}", [...$details, 'centre' => $order->centre_name], $by instanceof StaffMember ? $order->centre_name : null);
    }

    /**
     * The branch that has the order, and head office. A branch does not hear of orders of another one.
     *
     * @param  array<string, string>  $values
     * @param  list<string>  $roles
     */
    public function toVendor(Order $order, string $template, array $values, array $roles = VendorMember::ORDERS): void
    {
        $this->send($order, $template, $values, $order->vendor->members()->where('status', 'active')->whereIn('role', $roles)->where(fn ($q) => $q->whereNull('branch_id')->when($order->branch_id, fn ($b, string $id) => $b->orWhere('branch_id', $id)))->get());
    }

    /** Only who has to act: the people of the branch. Without them, or without a branch, head office. */
    public function toBranch(Order $order, News|string $news): void
    {
        $people = $order->branch_id === null ? collect() : $order->vendor->members()->where(['status' => 'active', 'branch_id' => $order->branch_id])->get();
        $people->isEmpty() && $people = $order->vendor->members()->where('status', 'active')->whereIn('role', VendorMember::ORDERS)->whereNull('branch_id')->get();
        $news instanceof News ? $this->send($order, 'order_news', ['news' => $news->value], $people) : $this->send($order, 'order_new', ['total' => Money::text($order->total_cents, Country::of($order->vendor->country)->sign), 'day' => $news], $people);
    }

    /**
     * @param  array<string, string>  $values
     * @param  iterable<VendorMember>  $people
     */
    private function send(Order $order, string $template, array $values, iterable $people): void
    {
        foreach ($people as $member) {
            $this->messenger->fromHq($template, ['centre' => $order->vendor->name, 'number' => (string) $order->number, 'link' => route('sign-in'), ...$values], $member->phone, "order:{$order->id}");
        }
    }

    public function newsToVendor(Order $order, News $news): void
    {
        // What comes back is also the work of a returns officer.
        $this->toVendor($order, 'order_news', ['news' => $news->value], in_array($news, [News::SomethingComesBack, News::AskedReferee, News::Decided], true) ? [...VendorMember::ORDERS, VendorMember::RETURNS] : VendorMember::ORDERS);
    }

    /** @return list<string> Phones of whoever asked and whoever said yes */
    public function buyers(Order $order): array
    {
        return $this->context->run($order->for_centre_id, function () use ($order): array {
            $request = BuyRequest::query()->findOrFail($order->request_id);

            return array_values(StaffMember::query()->where('status', 'active')->whereKey(array_filter([$request->asked_by, $request->answered_by]))->get()->map(fn (StaffMember $s): string => $s->phone)->all());
        });
    }

    /** To whoever asked and whoever said yes. */
    public function newsToCentre(Order $order, News $news): void
    {
        $phones = $this->buyers($order);
        $this->context->run($order->for_centre_id, function () use ($order, $news, $phones): void {
            foreach ($phones as $phone) {
                $this->messenger->toStaff('order_news', ['centre' => $order->centre_name, 'number' => (string) $order->number, 'news' => $news->value, 'link' => route('centre.order', $order->id)], $phone);
            }
        });
    }
}
