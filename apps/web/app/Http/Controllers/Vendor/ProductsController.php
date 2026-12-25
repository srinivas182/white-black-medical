<?php

declare(strict_types=1);

namespace App\Http\Controllers\Vendor;

use App\Http\Requests\ProductRequest;
use App\Prices\Money;
use App\Shop\Product;
use App\Shop\Products;
use App\Shop\StoreRules;
use App\Shop\VendorReport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Inertia\Inertia;
use Inertia\Response;

final class ProductsController extends VendorController
{
    public function __construct(VendorReport $report, private readonly Products $products)
    {
        parent::__construct($report);
    }

    public function index(Request $request): Response
    {
        return Inertia::render('vendor/Products', [...$this->frame($request), 'products' => $this->report->lines($this->vendor($request))]);
    }

    public function create(Request $request, StoreRules $rules): Response
    {
        return Inertia::render('vendor/ProductForm', [...$this->frame($request), 'kinds' => $rules->kinds(), 'product' => null]);
    }

    public function store(ProductRequest $request): RedirectResponse
    {
        $product = $this->products->add($this->vendor($request), $request->words(), $request->offer(), $this->me($request));

        return to_route('vendor.product', $product->id)->with('message', $this->done('Saved', 'Now add a photo. Then send it to us.'));
    }

    public function show(Request $request, string $product): Response
    {
        return Inertia::render('vendor/Product', [...$this->frame($request), 'product' => $this->report->product($this->product($request, $product)), 'cold' => $this->product($request, $product)->cold]);
    }

    public function edit(Request $request, string $product, StoreRules $rules): Response
    {
        $found = $this->product($request, $product);

        return Inertia::render('vendor/ProductForm', [...$this->frame($request), 'kinds' => $rules->kinds(), 'product' => ['id' => $found->id, 'words' => $found->wanted, 'open' => $found->shown !== null]]);
    }

    public function update(ProductRequest $request, string $product): RedirectResponse
    {
        $found = $this->products->change($this->product($request, $product), $request->words(), $this->me($request));

        return to_route('vendor.product', $product)->with('message', $found->stage === 'approved' ? $this->done('Saved', 'It is the same as what centres see.') : $this->done('Saved', $found->shown === null ? 'Send it to us when it is ready.' : 'Centres see the old words until you send this and we say yes.'));
    }

    public function offer(Request $request, string $product): RedirectResponse
    {
        $data = $request->validate(ProductRequest::offerRules(), ProductRequest::offerMessages());
        $this->products->offer($this->product($request, $product), Money::parse($data['price']), $data['stock'], (int) $data['days'], $this->me($request), isset($data['cold']) ? (bool) $data['cold'] : null);

        return to_route('vendor.product', $product)->with('message', $this->done('Price and stock are saved', 'Centres see it at once.'));
    }

    public function photo(Request $request, string $product): RedirectResponse
    {
        $request->validate(['picture' => ['required', 'file', 'max:6144']], ['picture.required' => 'Choose a photo first.', 'picture.*' => 'This photo is too large. Make it smaller.']);
        $file = $request->file('picture');
        $this->products->addPhoto($this->product($request, $product), $file instanceof UploadedFile ? (string) $file->getContent() : '');

        return to_route('vendor.product', $product)->with('message', $this->done('The photo is added', 'The first photo is the one in the list.'));
    }

    public function movePhoto(Request $request, string $product, string $photo): RedirectResponse
    {
        $this->products->movePhoto($this->product($request, $product), $photo, $request->isMethod('delete'));

        return to_route('vendor.product', $product);
    }

    public function send(Request $request, string $product): RedirectResponse
    {
        $this->products->send($this->product($request, $product), $this->me($request));

        return to_route('vendor.product', $product)->with('message', $this->done('Sent', 'We look at it and answer. You see the answer here.'));
    }

    public function turn(Request $request, string $product): RedirectResponse
    {
        $off = (bool) $request->validate(['off' => ['required', 'boolean']])['off'];
        $this->products->turn($this->product($request, $product), $off, $this->me($request));

        return to_route('vendor.product', $product)->with('message', $off ? $this->done('Out of the store', 'Centres do not see it any more. You can put it back at any time.') : $this->done('Back in the store', 'Centres see it again.'));
    }

    /** Only products of the own shop. */
    private function product(Request $request, string $id): Product
    {
        return $this->vendor($request)->products()->with('vendor')->findOrFail($id);
    }
}
