<?php

namespace App\Http\Controllers\Api\V1\Invoice;

use App\Http\Controllers\Controller;
use App\Models\Order\Order;
use App\Services\Invoice\InvoiceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class InvoiceDownloadController extends Controller
{
    public function __construct(private readonly InvoiceService $invoiceService) {}

    /**
     * The invoice PDF, inline with `preview`, otherwise as a download. It holds the customer's
     * name, phone and address, so it needs the order's access token (`token`) as well as the
     * invoice number; a wrong or missing token gets the same 404 as an unknown invoice.
     */
    public function invoiceDownload(Request $request): JsonResponse|Response
    {
        $invoiceNumber = $request->query('invoice_number');

        if (! $invoiceNumber) {
            return responseMessage(message: 'Invoice number is required', code: 400);
        }

        $order = $this->invoiceService->findOrder($invoiceNumber);

        if (! $order instanceof Order || ! $order->hasAccessToken($request->query('token'))) {
            return responseMessage(message: 'Order not found for the provided invoice number', code: 404);
        }

        $pdf = $this->invoiceService->pdf($order);

        if ($request->has('preview')) {
            return response()->make($pdf->output(), 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'inline; filename="'.$order->invoice_number.'.pdf"',
            ]);
        }

        return response()->make($pdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$order->invoice_number.'.pdf"',
        ]);
    }

    /**
     * The order summary for the order result pages. Customer details are included only with
     * the order's access token (`token`); without it the summary has no personal data.
     */
    public function recentOrder(Request $request): JsonResponse
    {
        $invoiceNumber = $request->query('invoice_number');

        if (! $invoiceNumber) {
            return responseMessage(message: 'Invoice number is required', code: 400);
        }

        $order = $this->invoiceService->findOrder($invoiceNumber);

        if (! $order instanceof Order) {
            return responseMessage(message: 'Order not found for the provided invoice number', code: 404);
        }

        return successResponse($this->invoiceService->summary($order, $order->hasAccessToken($request->query('token'))));
    }
}
