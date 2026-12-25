<?php

declare(strict_types=1);

namespace App\Http\Controllers\Vendor;

use App\Http\Controllers\HandlesHelp;
use App\Support\Asker;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class HelpController extends VendorController
{
    use HandlesHelp;

    public function index(Request $request): Response
    {
        return Inertia::render('vendor/Help', [...$this->frame($request), ...$this->helpPage($request)]);
    }

    public function show(Request $request, string $help): Response
    {
        return Inertia::render('vendor/Help', [...$this->frame($request), ...$this->helpPage($request, $help)]);
    }

    public function store(Request $request): RedirectResponse
    {
        $new = $this->askHelp($request);

        return to_route('vendor.help.show', $new->id)->with('message', $this->done("Your question {$new->number} is sent", 'A person reads it. You get a message when the answer is here.'));
    }

    public function reply(Request $request, string $help): RedirectResponse
    {
        $this->replyHelp($request, $help);

        return to_route('vendor.help.show', $help)->with('message', $this->done('Sent', 'You get a message when the answer is here.'));
    }

    public function finish(Request $request, string $help): RedirectResponse
    {
        $this->closeHelp($request, $help);

        return to_route('vendor.help.show', $help)->with('message', $this->done('Good to hear', 'Write again below if it comes back.'));
    }

    protected function asker(Request $request): Asker
    {
        return new Asker('vendor', $this->account($request), $this->me($request)->name, vendorId: $this->vendor($request)->id, all: $this->me($request)->isAdmin());
    }
}
