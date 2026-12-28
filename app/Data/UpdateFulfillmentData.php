<?php

namespace App\Data;

use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Attributes\Validation\In;
use Spatie\LaravelData\Attributes\Validation\Max;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\CamelCaseMapper;

#[MapInputName(CamelCaseMapper::class)]
class UpdateFulfillmentData extends Data
{
    public function __construct(
        #[In('packed', 'shipped', 'delivered', 'cancelled')]
        public string $status,

        #[Max(120)]
        public ?string $trackingNumber = null,

        #[Max(80)]
        public ?string $carrier = null,
    ) {}
}
