<?php

declare(strict_types=1);

namespace App\Http\Controllers\Vendor;

use App\Shop\VendorLog;
use App\Shop\VendorMember;
use App\TheatreStock\UsedGoods;
use App\Updates\Updates;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

/** Goods of this vendor that hospitals have used in an operation. Never for whom. */
final class UsedGoodsController extends VendorController
{
    public function index(Request $request): Response
    {
        $this->open($request);
        $since = now()->subDays(90);
        $all = UsedGoods::query()->where('vendor_id', $this->vendor($request)->id)->where(fn ($q) => $q->where('created_at', '>=', $since)->orWhereNull('seen_at'))->orderByRaw('seen_at is null desc')->orderByDesc('created_at')->orderByDesc('id')->limit(300)->get()->toBase();
        $weeks = array_map(fn (int $n): Carbon => now()->startOfWeek()->subWeeks($n), array_reverse(range(0, 7)));

        return Inertia::render('vendor/Used', [...$this->frame($request),
            'rows' => array_values($all->map(fn (UsedGoods $g): array => ['id' => $g->id, 'centre' => $g->centre_name, 'name' => $g->name, 'batch' => $g->batch, 'serial' => $g->serial, 'amount' => $g->amount, 'day' => $g->day, 'brought' => $g->brought, 'back' => $g->back_at !== null, 'seen' => $g->seen_at === null ? null : ['by' => (string) $g->seen_by, 'answer' => $g->answer]])->all()),
            'weeks' => ['labels' => array_map(fn (Carbon $w): string => $w->format('j M'), $weeks), 'values' => array_map(fn (Carbon $w): int => (int) $all->whereNull('back_at')->filter(fn (UsedGoods $g): bool => $g->created_at->betweenIncluded($w, $w->copy()->endOfWeek()))->sum('amount'), $weeks)]]);
    }

    public function seen(Request $request, VendorLog $log): RedirectResponse
    {
        $this->open($request);
        $said = $request->validate(['answer' => ['nullable', 'string', 'max:200']], ['answer.*' => 'At most 200 letters.']);
        $of = UsedGoods::query()->where('vendor_id', $this->vendor($request)->id)->whereKey((string) $request->route('usedgoods'));
        $goods = $of->firstOrFail();
        $answer = str($said['answer'] ?? '')->squish()->toString();

        // Two people at once: the first one counts.
        if (UsedGoods::query()->whereKey($goods->id)->whereNull('seen_at')->update(['seen_at' => now(), 'seen_by' => $this->me($request)->name, 'answer' => $answer === '' ? null : $answer]) === 1) {
            $log->add($goods->vendor_id, $this->me($request), 'used.seen', ['product' => $goods->name, 'centre' => $goods->centre_name]);
        }

        return to_route('vendor.used')->with('message', $this->done('The hospital sees your answer', 'Orders, bills and money go as before, directly between you.'));
    }

    private function open(Request $request): void
    {
        abort_unless(app(Updates::class)->has('used-goods', $this->vendor($request)), 404);
        abort_unless(in_array($this->me($request)->role, VendorMember::ORDERS, true), 403);
    }
}
