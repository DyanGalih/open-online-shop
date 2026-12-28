<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\ProductService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProductIndexController extends Controller
{
    /**
     * Display a listing of active catalog products for API consumers.
     */
    public function __invoke(Request $request, ProductService $productService): JsonResponse
    {
        $perPage = (int) $request->input('per_page', 15);
        $products = $productService->paginateActiveProducts($perPage);

        return response()->json($products);
    }
}
