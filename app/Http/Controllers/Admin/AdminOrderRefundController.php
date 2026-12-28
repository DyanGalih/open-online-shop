<?php

namespace App\Http\Controllers\Admin;

use App\Data\RefundPaymentData;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\RefundService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class AdminOrderRefundController extends Controller
{
    public function __invoke(Order $order, RefundPaymentData $data, Request $request, RefundService $refundService): RedirectResponse
    {
        $refundService->refundOrder($order, $request->user(), $data);

        return redirect()->back()->with('success', 'Refund processed.');
    }
}
