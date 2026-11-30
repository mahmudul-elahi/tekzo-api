<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Order;

use App\Http\Controllers\Controller;
use App\Support\OrderStatus;
use Illuminate\Http\JsonResponse;

/**
 * Every order status with its customer-facing label, colour and place in the delivery flow.
 */
class OrderStatusController extends Controller
{
    public function __invoke(): JsonResponse
    {
        return successResponse(OrderStatus::all());
    }
}
