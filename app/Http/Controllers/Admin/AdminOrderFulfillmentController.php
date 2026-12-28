<?php

namespace App\Http\Controllers\Admin;

use App\Data\UpdateFulfillmentData;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\OrderManagementService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;

class AdminOrderFulfillmentController extends Controller
{
    public function __invoke(Order $order, UpdateFulfillmentData $data, OrderManagementService $orderManagementService): RedirectResponse
    {
        match ($data->status) {
            'packed' => $orderManagementService->markAsPacked($order),
            'shipped' => $orderManagementService->markAsShipped($order, $data->trackingNumber, $data->carrier),
            'delivered' => $orderManagementService->markAsDelivered($order),
            'cancelled' => $orderManagementService->cancelOrder($order),
            default => throw ValidationException::withMessages([
                'status' => "Unsupported fulfillment status '{$data->status}'.",
            ]),
        };

        return redirect()->back()->with('success', "Order fulfillment updated to {$data->status}.");
    }
}
