<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\Access\RoleBook;
use App\Http\Requests\StoreAsk;
use App\Shop\Catalogue;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** The store, for looking. Buying comes in sprint 6. */
final class StoreController extends CentreController
{
    public function __construct(RoleBook $roles, private readonly Catalogue $catalogue)
    {
        parent::__construct($roles);
    }

    public function index(StoreAsk $request): Response
    {
        $this->allow($request, Ability::SeeStore);

        return Inertia::render('centre/Store', [...$this->frame($request), ...$this->catalogue->page($request->asked())]);
    }

    public function show(Request $request, string $product): Response
    {
        $this->allow($request, Ability::SeeStore);

        return Inertia::render('centre/Product', [...$this->frame($request), 'product' => $this->catalogue->product($product)]);
    }
}
