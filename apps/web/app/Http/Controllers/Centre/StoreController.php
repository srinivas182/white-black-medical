<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\Access\RoleBook;
use App\Buying\BuyReport;
use App\Buying\OrderRules;
use App\Http\Requests\StoreAsk;
use App\Shop\Catalogue;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/** The store: look, compare, and find what a job needs. */
final class StoreController extends CentreController
{
    public function __construct(RoleBook $roles, private readonly Catalogue $catalogue)
    {
        parent::__construct($roles);
    }

    public function index(StoreAsk $request, BuyReport $buying, OrderRules $rules): Response
    {
        $this->allow($request, Ability::SeeStore);

        return Inertia::render('centre/Store', [...$this->frame($request), ...$this->catalogue->page($request->asked()), 'basket' => $buying->count($this->me($request)), 'needs' => array_map(fn (array $n): array => ['key' => $n['key'], 'title' => $n['title'], 'area' => $n['area']], $rules->needs())]);
    }

    public function show(Request $request, string $product, BuyReport $buying): Response
    {
        $this->allow($request, Ability::SeeStore);

        return Inertia::render('centre/Product', [...$this->frame($request), 'product' => $this->catalogue->product($product), 'basket' => $buying->count($this->me($request))]);
    }

    public function compare(Request $request, BuyReport $buying): Response
    {
        $this->allow($request, Ability::SeeStore);
        $ids = array_values(array_filter(explode(',', $request->string('of')->toString()), Str::isUuid(...)));

        return Inertia::render('centre/Compare', [...$this->frame($request), 'products' => $this->catalogue->compare($ids), 'basket' => $buying->count($this->me($request))]);
    }

    public function need(Request $request, string $need, BuyReport $buying, OrderRules $rules): Response
    {
        $this->allow($request, Ability::SeeStore);
        $found = array_column($rules->needs(), null, 'key')[$need] ?? abort(404);

        return Inertia::render('centre/Need', [...$this->frame($request), 'title' => $found['title'], 'items' => $this->catalogue->forNeed($found['items']), 'basket' => $buying->count($this->me($request))]);
    }
}
