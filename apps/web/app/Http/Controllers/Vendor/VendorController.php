<?php

declare(strict_types=1);

namespace App\Http\Controllers\Vendor;

use App\Http\Controllers\Controller;
use App\Shop\Vendor;
use App\Shop\VendorMember;
use App\Shop\VendorReport;
use Illuminate\Http\Request;
use RuntimeException;

/** Base for every page of a vendor. */
abstract class VendorController extends Controller
{
    public function __construct(protected readonly VendorReport $report) {}

    protected function me(Request $request): VendorMember
    {
        $me = $request->attributes->get(VendorMember::class);

        return $me instanceof VendorMember ? $me : throw new RuntimeException('No shop is open.');
    }

    protected function vendor(Request $request): Vendor
    {
        return $this->me($request)->vendor;
    }

    protected function admin(Request $request): void
    {
        abort_unless($this->me($request)->isAdmin(), 403);
    }

    /** Not for people of one branch. */
    protected function head(Request $request): void
    {
        abort_unless($this->me($request)->branch_id === null, 403);
    }

    /** @return array<string, mixed> */
    protected function frame(Request $request): array
    {
        return $this->report->frame($this->me($request));
    }
}
