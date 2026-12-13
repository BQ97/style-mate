<?php

namespace App\Support;

use App\Models\PaymentOrder;
use Illuminate\Support\Str;

class MockPaymentGateway implements PaymentGateway
{
    /** @param array<string, mixed> $options */
    public function pay(PaymentOrder $order, array $options = []): PaymentResult
    {
        if (($options['simulate_success'] ?? true) !== true) {
            return new PaymentResult(false, 'mock', errorCode: 'mock_payment_failed');
        }

        return new PaymentResult(true, 'mock', providerReference: 'mock-'.Str::uuid());
    }
}
