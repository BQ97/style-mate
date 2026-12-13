<?php

namespace App\Support;

use App\Models\PaymentOrder;

interface PaymentGateway
{
    /** @param array<string, mixed> $options */
    public function pay(PaymentOrder $order, array $options = []): PaymentResult;
}
