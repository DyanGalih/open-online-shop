<?php

namespace App\Services;

use App\Data\CartAddData;

class CartService
{
    /**
     * @param  array<int|string, int>  $cart
     * @return array<int|string, int>
     */
    public function addProduct(array $cart, CartAddData $data): array
    {
        if (isset($cart[$data->productId])) {
            $cart[$data->productId] += $data->quantity;
        } else {
            $cart[$data->productId] = $data->quantity;
        }

        return $cart;
    }

    /**
     * @param  array<int|string, int>  $cart
     * @return array<int|string, int>
     */
    public function removeProduct(array $cart, string $productId): array
    {
        unset($cart[$productId]);

        return $cart;
    }
}
