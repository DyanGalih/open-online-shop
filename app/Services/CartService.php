<?php

namespace App\Services;

use App\Data\CartAddData;
use App\Models\Product;
use Illuminate\Validation\ValidationException;

class CartService
{
    public const int MAX_ITEM_QUANTITY = 99;

    /**
     * @param  array<int|string, int>  $cart
     * @return array<int|string, int>
     */
    public function addProduct(array $cart, CartAddData $data): array
    {
        $newQuantity = ($cart[$data->productId] ?? 0) + $data->quantity;
        $this->validateQuantityForProduct((string) $data->productId, $newQuantity);
        $cart[$data->productId] = $newQuantity;

        return $cart;
    }

    /**
     * @param  array<int|string, int>  $cart
     * @return array<int|string, int>
     */
    public function updateQuantity(array $cart, string $productId, int $quantity): array
    {
        if ($quantity <= 0) {
            unset($cart[$productId]);

            return $cart;
        }

        $this->validateQuantityForProduct($productId, $quantity);
        $cart[$productId] = $quantity;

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

    /**
     * @return array<int|string, int>
     */
    public function clearCart(): array
    {
        return [];
    }

    /**
     * @throws ValidationException
     */
    public function validateQuantityForProduct(string $productId, int $quantity): void
    {
        if ($quantity < 1 || $quantity > self::MAX_ITEM_QUANTITY) {
            throw ValidationException::withMessages([
                'quantity' => 'Quantity must be between 1 and '.self::MAX_ITEM_QUANTITY.'.',
            ]);
        }

        $product = Product::query()->find($productId);

        if (! $product || $product->status !== 'active') {
            throw ValidationException::withMessages([
                'productId' => 'Product is unavailable.',
            ]);
        }

        if (! $product->is_digital && $product->stock < $quantity) {
            throw ValidationException::withMessages([
                'quantity' => "Insufficient stock for {$product->name}.",
            ]);
        }
    }
}
