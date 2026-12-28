<?php

namespace App\Data;

use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\DataCollection;
use Spatie\LaravelData\Mappers\CamelCaseMapper;

#[MapInputName(CamelCaseMapper::class)]
class CheckoutDetailsData extends Data
{
    public function __construct(
        /** @var DataCollection<int, CartItemDetailsData> */
        public DataCollection $cartItems,
        public int $total,
        public bool $requiresShipping,
        public int $subtotal = 0,
        public int $shipping = 0,
        public int $tax = 0,
        public int $discount = 0,
        public ?string $discountCode = null,
    ) {}
}
