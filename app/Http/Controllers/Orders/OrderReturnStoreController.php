<?php

namespace App\Http\Controllers\Orders;

use App\Data\ReturnRequestData;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\ReturnService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class OrderReturnStoreController extends Controller
{
    public function __invoke(Order $order, ReturnRequestData $data, Request $request, ReturnService $returnService): RedirectResponse
    {
        $returnService->requestReturn($order, $request->user(), $data);

        return redirect()->back()->with('success', 'Return request submitted.');
    }
}
