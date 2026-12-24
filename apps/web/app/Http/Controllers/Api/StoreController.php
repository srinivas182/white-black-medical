<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Access\Ability;
use App\Access\RoleBook;
use App\Http\Controllers\Centre\CentreController as InsideCentre;
use App\Http\Requests\StoreAsk;
use App\Shop\Catalogue;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The store in the care app. */
final class StoreController extends InsideCentre
{
    public function __construct(RoleBook $roles, private readonly Catalogue $catalogue)
    {
        parent::__construct($roles);
    }

    public function index(StoreAsk $request): JsonResponse
    {
        $this->allow($request, Ability::SeeStore);

        return response()->json($this->catalogue->page($request->asked()));
    }

    public function show(Request $request, string $centre, string $product): JsonResponse
    {
        $this->allow($request, Ability::SeeStore);

        return response()->json(['product' => $this->catalogue->product($product)]);
    }
}
