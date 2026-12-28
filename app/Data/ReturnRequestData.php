<?php

namespace App\Data;

use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Attributes\Validation\In;
use Spatie\LaravelData\Attributes\Validation\Max;
use Spatie\LaravelData\Attributes\Validation\Required;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\CamelCaseMapper;

#[MapInputName(CamelCaseMapper::class)]
class ReturnRequestData extends Data
{
    public function __construct(
        #[Required]
        #[Max(1000)]
        public string $reason,

        #[In('refund', 'exchange')]
        public string $resolution = 'refund',
    ) {}
}
