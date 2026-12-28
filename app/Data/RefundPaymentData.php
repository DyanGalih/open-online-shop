<?php

namespace App\Data;

use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Attributes\Validation\Max;
use Spatie\LaravelData\Attributes\Validation\Min;
use Spatie\LaravelData\Attributes\Validation\Required;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\CamelCaseMapper;

#[MapInputName(CamelCaseMapper::class)]
class RefundPaymentData extends Data
{
    public function __construct(
        #[Min(1)]
        public int $amount,

        #[Required]
        #[Max(1000)]
        public string $reason,

        #[Required]
        #[Max(120)]
        public string $idempotencyKey,
    ) {}
}
