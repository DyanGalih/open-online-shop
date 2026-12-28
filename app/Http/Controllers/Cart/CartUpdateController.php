<?php

namespace App\Http\Controllers\Cart;

use App\Data\CartUpdateData;
use App\Http\Controllers\Controller;
use App\Services\CartService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class CartUpdateController extends Controller
{
    public function __invoke(CartUpdateData $data, Request $request, CartService $cartService): RedirectResponse
    {
        /** @var array<int|string, int> $cart */
        $cart = $request->session()->get('cart', []);
        $request->session()->put('cart', $cartService->updateQuantity($cart, $data->productId, $data->quantity));

        return redirect()->back()->with('success', 'Cart updated.');
    }
}
