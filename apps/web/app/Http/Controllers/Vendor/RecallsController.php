<?php

declare(strict_types=1);

namespace App\Http\Controllers\Vendor;

use App\Safety\NoticeDesk;
use App\Safety\NoticeReport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** Calling back a batch. Every centre that bought it hears it at once. */
final class RecallsController extends VendorController
{
    public function index(Request $request, NoticeReport $notices): Response
    {
        return Inertia::render('vendor/Recalls', [...$this->frame($request), ...$notices->vendorPage($this->vendor($request))]);
    }

    public function store(Request $request, NoticeDesk $desk): RedirectResponse
    {
        $this->admin($request);
        $data = $request->validate(['product' => ['required', 'uuid'], 'all' => ['required', 'boolean'], 'batch' => ['nullable', 'required_if:all,false,0', 'string', 'max:60', 'regex:/[\p{L}\p{N}]/u'], 'why' => ['required', 'string', 'min:10', 'max:1000'], 'todo' => ['required', 'string', 'min:10', 'max:500']],
            ['product.*' => 'Choose the product.', 'batch.*' => 'Type the batch, or choose all batches.', 'why.*' => 'Say what is wrong with it.', 'todo.*' => 'Say what a centre has to do now.']);
        $product = $this->vendor($request)->products()->whereKey($data['product'])->firstOrFail();
        $notice = DB::transaction(fn () => $desk->recall($product, $data['all'] ? null : trim($data['batch']), trim($data['why']), trim($data['todo']), $this->me($request)));
        $told = $notice->centres()->count();

        return to_route('vendor.recalls')->with('message', $this->done($told === 1 ? '1 centre is told' : "{$told} centres are told", 'You see here who has answered. HQ sees it too.'));
    }
}
