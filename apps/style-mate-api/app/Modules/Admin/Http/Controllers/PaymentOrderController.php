<?php

namespace App\Modules\Admin\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\PaymentOrderIndexRequest;
use App\Models\PaymentOrder;
use App\Routing\Attributes\Get;
use App\Routing\Attributes\Middleware;
use App\Routing\Attributes\RouteGroup;

#[RouteGroup('admin')]
#[Middleware(['auth:sanctum', 'admin'])]
class PaymentOrderController extends Controller
{
    #[Get('payment-orders', name: 'admin.payment-order.index')]
    public function index(PaymentOrderIndexRequest $request): array
    {
        $filters = $request->validated();
        $query = PaymentOrder::query()
            ->where('business_type', 'subscription')
            ->with([
                'store:id,name',
                'createdByEmployee:id,name,nickname',
                'latestAttempt:id,payment_order_id,attempt_number,provider,status,error_code,created_at',
            ])
            ->withCount('attempts');

        if (isset($filters['order_id'])) {
            $query->whereKey($filters['order_id']);
        }

        if (isset($filters['store_id'])) {
            $query->where('store_id', $filters['store_id']);
        }

        if (isset($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        return [200, $query->orderByDesc('id')->paginate(
            perPage: $filters['per_page'],
            page: $filters['current_page'] ?? 1,
        )];
    }
}
