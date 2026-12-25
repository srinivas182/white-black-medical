<?php

declare(strict_types=1);

namespace App\Http\Controllers\Hq;

use App\Access\HqAbility;
use App\Buying\OrderReport;
use App\Http\Controllers\Vendor\ShopController;
use App\Shop\Licence;
use App\Shop\Licences;
use App\Shop\Product;
use App\Shop\Products;
use App\Shop\StoreReport;
use App\Shop\Vendor;
use App\Shop\Vendors;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as Plain;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Vendors, licences and products that wait for an answer. */
final class StoreController extends HqController
{
    public function index(Request $request, StoreReport $report, OrderReport $orders): Response
    {
        $this->allow($request, HqAbility::HandleStore);

        return Inertia::render('hq/Store', [...$this->frame($request), ...$report->overview(mb_substr($request->string('find')->squish()->toString(), 0, 80)), 'buying' => $orders->forHq()]);
    }

    public function vendor(Request $request, string $vendor, StoreReport $report): Response
    {
        $this->allow($request, HqAbility::HandleStore);

        return Inertia::render('hq/Vendor', [...$this->frame($request), 'vendor' => $report->vendor(Vendor::query()->findOrFail($vendor))]);
    }

    public function check(Request $request, string $vendor, Vendors $vendors): RedirectResponse
    {
        $this->allow($request, HqAbility::HandleStore);
        $checks = $request->validate(['checks' => ['present', 'array'], 'checks.*' => [Rule::in(Vendor::CHECKS), 'distinct']])['checks'];
        DB::transaction(fn () => $vendors->check(Vendor::query()->findOrFail($vendor), array_values($checks), $this->me($request)));

        return to_route('hq.vendor', $vendor);
    }

    public function decide(Request $request, string $vendor, Vendors $vendors): RedirectResponse
    {
        $this->allow($request, HqAbility::HandleStore);
        $data = $request->validate(['answer' => ['required', Rule::in(['approve', 'refuse', 'pause', 'open'])], 'reason' => ['required_if:answer,refuse,pause', 'nullable', 'string', 'max:300']], ['reason.*' => 'Type the reason. The vendor can read it.']);
        DB::transaction(fn () => $vendors->decide(Vendor::query()->findOrFail($vendor), $data['answer'], $data['reason'] ?? null, $this->me($request)));

        return to_route('hq.vendor', $vendor)->with('message', match ($data['answer']) {
            'approve' => $this->done('The shop is open', 'Its products still need your yes, one by one.'), 'refuse' => $this->done('You said no', 'The vendor gets a message, reads why, and can correct it.'),
            'pause' => $this->done('The shop is closed for now', 'All its products are gone from the store at once.'), default => $this->done('The shop is open again', 'Its products are back in the store.'),
        });
    }

    public function licencePicture(Request $request, string $licence, Licences $licences): Plain
    {
        $this->allow($request, HqAbility::HandleStore);

        return ShopController::jpg($licences->picture(Licence::query()->findOrFail($licence)));
    }

    public function licence(Request $request, string $licence, Licences $licences): RedirectResponse
    {
        $this->allow($request, HqAbility::HandleStore);
        [$yes, $reason] = $this->answer($request);
        $found = Licence::query()->with('vendor')->findOrFail($licence);
        DB::transaction(fn () => $licences->decide($found, $yes, $reason, $this->me($request)));

        return to_route('hq.vendor', $found->vendor_id)->with('message', $yes ? $this->done('The licence is good', 'We remind the vendor 60, 30 and 7 days before it ends.') : $this->done('You said no', 'The vendor gets a message and reads why.'));
    }

    public function product(Request $request, string $product, StoreReport $report): Response
    {
        $this->allow($request, HqAbility::HandleStore);

        return Inertia::render('hq/Product', [...$this->frame($request), 'product' => $report->product(Product::query()->with('vendor')->findOrFail($product))]);
    }

    public function decideProduct(Request $request, string $product, Products $products): RedirectResponse
    {
        $this->allow($request, HqAbility::HandleStore);
        [$yes, $reason] = $this->answer($request);
        $seen = $request->string('seen')->toString();
        DB::transaction(fn () => $products->decide(Product::query()->with('vendor')->findOrFail($product), $yes, $reason, $seen, $this->me($request)));
        $next = Product::query()->where('stage', 'waiting')->orderBy('sent_at')->orderBy('id')->first();

        return ($next === null ? to_route('hq.store') : to_route('hq.product', $next->id))->with('message', $yes ? $this->done('It is in the store', $next === null ? 'Nothing else waits.' : 'This is the next one.') : $this->done('You said no', $next === null ? 'The vendor reads why. Nothing else waits.' : 'The vendor reads why. This is the next one.'));
    }

    /** @return array{bool, ?string} */
    private function answer(Request $request): array
    {
        $data = $request->validate(['yes' => ['required', 'boolean'], 'reason' => ['required_if:yes,false,0', 'nullable', 'string', 'max:300']], ['reason.*' => 'Type the reason. The vendor can read it.']);

        return [(bool) $data['yes'], $data['reason'] ?? null];
    }
}
