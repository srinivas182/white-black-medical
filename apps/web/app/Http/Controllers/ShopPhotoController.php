<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Shop\Products;
use Illuminate\Http\Response;

final class ShopPhotoController extends Controller
{
    public function __invoke(string $photo, Products $products): Response
    {
        return response($products->photo($photo) ?? abort(404), 200, ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'public, max-age=31536000, immutable', 'Cross-Origin-Resource-Policy' => 'cross-origin']);
    }
}
