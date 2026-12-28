<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Default Checkout Shipping & Tax Policy
    |--------------------------------------------------------------------------
    |
    | All monetary values are stored as integer minor/whole units matching
    | Product::$price and Order::$total_amount. Tax uses integer percent
    | rounded half-up via integer arithmetic.
    |
    */
    'currency' => (string) env('SHOP_CURRENCY', 'IDR'),
    'shipping_fee' => (int) env('SHOP_SHIPPING_FEE', 15000),
    'tax_rate_percent' => (int) env('SHOP_TAX_RATE_PERCENT', 11),
];
