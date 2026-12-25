<?php

declare(strict_types=1);

namespace App\Http\Controllers\Hq;

use App\Access\HqAbility;
use App\Safety\NoticeDesk;
use App\Safety\NoticeReport;
use App\Safety\SafetyNotice;
use App\Shop\Product;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Backups, notices to centres, and what people of HQ opened. */
final class SafetyController extends HqController
{
    public function index(Request $request, NoticeReport $report): Response
    {
        $this->allow($request, HqAbility::HandleSafety);

        return Inertia::render('hq/Safety', [...$this->frame($request), ...$report->hqPage(trim($request->string('find')->limit(80, '')->toString()))]);
    }

    /** A vendor that does not do it itself, or that is gone. */
    public function recall(Request $request, NoticeDesk $desk): RedirectResponse
    {
        $this->allow($request, HqAbility::HandleSafety);
        $data = $request->validate(['product' => ['required', 'uuid'], 'whole' => ['required', 'boolean'], 'batch' => ['nullable', 'required_if:whole,false,0', 'string', 'max:60', 'regex:/[\p{L}\p{N}]/u'], 'words' => ['required', 'string', 'min:10', 'max:1000'], 'todo' => ['required', 'string', 'min:10', 'max:500']],
            ['product.*' => 'Choose the product.', 'batch.*' => 'Type the batch, or choose all batches.', 'words.*' => 'Say what is wrong with it.', 'todo.*' => 'Say what a centre has to do now.']);
        $product = Product::query()->whereNotNull('shown')->whereKey($data['product'])->firstOrFail();

        return $this->told(DB::transaction(fn () => $desk->recall($product, $data['whole'] ? null : trim($data['batch']), trim($data['words']), trim($data['todo']), $this->me($request))));
    }

    public function tell(Request $request, NoticeDesk $desk): RedirectResponse
    {
        $this->allow($request, HqAbility::HandleSafety);
        $data = $request->validate([
            'kind' => ['required', Rule::in(['privacy', 'news'])], 'title' => ['required', 'string', 'max:160'], 'words' => ['required', 'string', 'min:10', 'max:1000'], 'todo' => ['required', 'string', 'min:10', 'max:500'],
            'all' => ['required', 'boolean'], 'centres' => ['array', 'max:1500', 'required_if:all,false,0'], 'centres.*' => ['uuid'],
        ], ['kind.*' => 'Choose what it is.', 'title.*' => 'Type a short title.', 'words.*' => 'Say what happened.', 'todo.*' => 'Say what a centre has to do now.', 'centres.*' => 'Choose at least one centre.']);

        return $this->told(DB::transaction(fn () => $desk->fromHq($data['kind'], trim($data['title']), trim($data['words']), trim($data['todo']), $data['all'] ? [] : array_values($data['centres']), $this->me($request))));
    }

    private function told(SafetyNotice $notice): RedirectResponse
    {
        $told = $notice->centres()->count();

        return to_route('hq.safety')->with('message', $this->done($told === 1 ? '1 centre is told' : "{$told} centres are told", 'You see here who has answered.'));
    }
}
