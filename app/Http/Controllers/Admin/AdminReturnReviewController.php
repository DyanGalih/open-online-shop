<?php

namespace App\Http\Controllers\Admin;

use App\Data\ReturnReviewData;
use App\Http\Controllers\Controller;
use App\Models\OrderReturn;
use App\Services\ReturnService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class AdminReturnReviewController extends Controller
{
    public function __invoke(OrderReturn $orderReturn, ReturnReviewData $data, Request $request, ReturnService $returnService): RedirectResponse
    {
        $returnService->reviewReturn($orderReturn, $request->user(), $data);

        return redirect()->back()->with('success', "Return status updated to {$data->status}.");
    }
}
