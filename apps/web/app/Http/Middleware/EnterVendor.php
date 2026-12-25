<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Shop\Vendor;
use App\Shop\VendorLog;
use App\Shop\VendorMember;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Opens the shop that the person chose after sign-in. The team list is read each time, so stopped access ends at once. */
final readonly class EnterVendor
{
    /** First page, and all pages, of a role that is not for everything. */
    private const array OWN = [
        VendorMember::SALES => ['vendor.quotes', ['vendor.quotes', 'vendor.quotes.*', 'vendor.help', 'vendor.help.*']],
        VendorMember::RETURNS => ['vendor.service', ['vendor.service', 'vendor.service.*', 'vendor.back', 'vendor.back.*', 'vendor.help', 'vendor.help.*']],
    ];

    public function __construct(private VendorLog $log) {}

    public static function choose(Request $request, string $vendorId): void
    {
        $request->session()->put('vendor_id', $vendorId);
    }

    /** @param  Closure(Request): Response  $next */
    public function handle(Request $request, Closure $next): Response
    {
        $id = $request->session()->get('vendor_id');
        $member = is_string($id) ? VendorMember::query()->with('vendor')->where(['vendor_id' => $id, 'account_id' => $request->user()?->getAuthIdentifier()])->first() : null;

        if ($member === null || ! $member->mayEnter()) {
            $request->session()->forget('vendor_id');

            return to_route('start')->with('message', ['kind' => 'stopped', 'title' => 'Choose where you work', 'text' => 'You have no open access there. Ask the admin of the vendor if this is wrong.']);
        }

        if ($member->status === 'invited') {
            $member->update(['status' => 'active']);
            $this->log->add($member->vendor_id, $member, 'team.came');
        }

        // Closed unless it stands here: a new page of a vendor is not for a branch by itself.
        if ($member->branch_id !== null && ! $request->routeIs('vendor.branch', 'vendor.branch.*', 'vendor.orders', 'vendor.order', 'vendor.order.*', 'vendor.deliveries', 'vendor.deliveries.*', 'vendor.service', 'vendor.service.*', 'vendor.help', 'vendor.help.*')) {
            return $request->routeIs('vendor.home') ? to_route('vendor.branch', $member->branch_id) : abort(403);
        }

        // The same for people with one kind of work.
        $own = self::OWN[$member->role] ?? null;

        if ($own !== null && ! $request->routeIs(...$own[1])) {
            return $request->routeIs('vendor.home') ? to_route($own[0]) : abort(403);
        }

        $request->attributes->set(VendorMember::class, $member);
        $request->attributes->set(Vendor::class, $member->vendor);

        return $next($request);
    }
}
