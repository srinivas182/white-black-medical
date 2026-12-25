<?php

declare(strict_types=1);

namespace App\Buying;

use App\Activity\ActivityLog;
use App\Centres\StaffMember;
use App\Messages\Messenger;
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
    public function step(Order $order, StaffMember|VendorMember|string $by, string $action, string $text, array $details = []): void
    {
        $details = ['number' => (string) $order->number, 'vendor' => $order->vendor->name, ...$details];
        DB::table('order_events')->insert(['order_id' => $order->id, 'side' => $by instanceof StaffMember ? 'centre' : ($by instanceof VendorMember ? 'vendor' : 'hq'), 'text' => $text, 'created_at' => now()]);
        $this->context->run($order->for_centre_id, fn () => $by instanceof StaffMember ? $this->log->centre($by, "order.{$action}", $details) : $this->log->centre(null, "order.{$action}", $details, $by instanceof VendorMember ? $order->vendor->name : $by));
        $this->vendorLog->add($order->vendor_id, $by instanceof VendorMember ? $by : null, "order.{$action}", [...$details, 'centre' => $order->centre_name], $by instanceof StaffMember ? $order->centre_name : null);
    }

    /** @param  array<string, string>  $values */
    public function toVendor(Order $order, string $template, array $values): void
    {
        foreach ($order->vendor->members()->where('status', 'active')->get() as $member) {
            $this->messenger->fromHq($template, ['centre' => $order->vendor->name, 'number' => (string) $order->number, 'link' => route('sign-in'), ...$values], $member->phone, "order:{$order->id}");
        }
    }

    public function newsToVendor(Order $order, News $news): void
    {
        $this->toVendor($order, 'order_news', ['news' => $news->value]);
    }

    /** To whoever asked and whoever said yes. */
    public function newsToCentre(Order $order, News $news): void
    {
        $this->context->run($order->for_centre_id, function () use ($order, $news): void {
            $request = BuyRequest::query()->findOrFail($order->request_id);

            foreach (StaffMember::query()->where('status', 'active')->whereKey(array_filter([$request->asked_by, $request->answered_by]))->get() as $person) {
                $this->messenger->toStaff('order_news', ['centre' => $order->centre_name, 'number' => (string) $order->number, 'news' => $news->value, 'link' => route('centre.order', $order->id)], $person->phone);
            }
        });
    }
}
