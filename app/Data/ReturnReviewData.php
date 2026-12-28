<?php

namespace App\Data;

use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Attributes\Validation\In;
use Spatie\LaravelData\Attributes\Validation\Max;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\CamelCaseMapper;

#[MapInputName(CamelCaseMapper::class)]
class ReturnReviewData extends Data
{
    public function __construct(
        #[In('approved', 'rejected', 'completed')]
        public string $status,

        public bool $restockItems = false,

        #[Max(120)]
        public ?string $returnTrackingNumber = null,
    ) {}
}
