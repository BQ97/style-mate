<?php

namespace App\Support;

final readonly class PaymentResult
{
    public function __construct(
        public bool $succeeded,
        public string $provider,
        public ?string $providerReference = null,
        public ?string $errorCode = null,
    ) {}
}
