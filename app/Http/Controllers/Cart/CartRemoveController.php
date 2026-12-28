<?php

namespace App\Http\Controllers\Cart;

use App\Http\Controllers\Controller;
use App\Services\CartService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class CartRemoveController extends Controller
{
    public function __invoke(Request $request, string $product_id, CartService $cartService): RedirectResponse
    {
        /** @var array<int|string, int> $cart */
        $cart = $request->session()->get('cart', []);
        $request->session()->put('cart', $cartService->removeProduct($cart, $product_id));

        return redirect()->back()->with('success', 'Product removed from cart.');
    }
}
