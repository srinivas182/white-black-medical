<?php

declare(strict_types=1);

namespace App\Buying;

use App\Country\Country;
use Illuminate\Support\Facades\DB;
use Throwable;

/** Called by the scheduler. Nobody has to remember who should have answered. Each thing is said once. */
final readonly class OrderWatch
{
    public function __construct(private OrderTalk $talk, private Returns $returns) {}

    public function look(): int
    {
        $today = Country::of(config()->string('platform.country'))->today()->toDateString();
        $told = 0;

        foreach (Order::query()->where(fn ($q) => $q->where('stage', 'sent')->where('answer_by', '<', now()))->orWhere(fn ($q) => $q->whereIn('stage', ['accepted', 'on_way'])->where('deliver_by', '<', $today))->lazyById(200) as $order) {
            $what = $order->stage === 'sent' ? 'answer' : 'late';
            $order->hasTold($what) || $told += $this->safely(fn () => $this->order($order->id, $what));
        }

        foreach (OrderReturn::query()->whereIn('stage', ['asked', 'agreed', 'settled'])->where('told', false)->where('due_at', '<', now())->lazyById(200) as $return) {
            $told += $this->safely(fn () => $this->back($return->id));
        }

        return $told;
    }

    // Orders that a branch leaves lying: BranchDesk::moveLate().

    private function order(string $id, string $what): int
    {
        $order = Order::query()->with('vendor')->lockForUpdate()->findOrFail($id);

        if ($order->hasTold($what) || ($what === 'answer') !== ($order->stage === 'sent')) {
            return 0;
        }

        $order->update(['told' => [...$order->told, $what]]);
        $this->talk->newsToCentre($order, $what === 'answer' ? News::NoAnswer : News::NotThere);
        $this->talk->newsToVendor($order, $what === 'answer' ? News::YourAnswerIsLate : News::YourGoodsAreLate);

        return 1;
    }

    private function back(string $id): int
    {
        $return = OrderReturn::query()->with('order.vendor')->lockForUpdate()->findOrFail($id);

        if ($return->told || ! $this->returns->mayAskReferee($return)) {
            return 0;
        }

        $return->update(['told' => true]);
        // After "solved" it is the centre that is quiet. Nobody has to be asked again.
        $return->stage === 'settled' || $this->talk->newsToCentre($return->order, News::NotSolved);

        return 1;
    }

    /** One order with a fault does not stop the others. */
    private function safely(callable $work): int
    {
        try {
            return DB::transaction(fn (): int => $work());
        } catch (Throwable $e) {
            report($e);

            return 0;
        }
    }
}
