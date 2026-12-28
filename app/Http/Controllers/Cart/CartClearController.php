<?php

namespace App\Http\Controllers\Cart;

use App\Http\Controllers\Controller;
use App\Services\CartService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class CartClearController extends Controller
{
    public function __invoke(Request $request, CartService $cartService): RedirectResponse
    {
        $request->session()->put('cart', $cartService->clearCart());

        return redirect()->back()->with('success', 'Cart cleared.');
    }
}
