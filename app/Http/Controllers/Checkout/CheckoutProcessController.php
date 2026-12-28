<?php

namespace App\Http\Controllers\Checkout;

use App\Data\CheckoutData;
use App\Http\Controllers\Controller;
use App\Services\CheckoutService;
use App\Services\PaymentService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

class CheckoutProcessController extends Controller
{
    public function __invoke(CheckoutData $data, Request $request, CheckoutService $checkoutService, PaymentService $paymentService): Response
    {
        $cart = $request->session()->get('cart', []);

        if (empty($cart)) {
            return redirect('/')->with('error', 'Cart is empty');
        }

        $result = $checkoutService->processCheckout($data, $cart, $request->user());
        $order = $result['order'];

        // Only log in if the user account was genuinely created as new (prevents account takeover)
        if ($result['is_new_user']) {
            Auth::login($result['user']);
        }

        $request->session()->forget('cart');

        if ($order->payment_method === 'midtrans') {
            $paymentUrl = $paymentService->createPayment($order);

            $request->session()->flash('session_key', $order->session_key);

            return Inertia::location($paymentUrl);
        }

        return redirect()->route('orders.show', $order->id)
            ->with('success', 'Order created. Please upload payment proof.')
            ->with('session_key', $order->session_key);
    }
}
