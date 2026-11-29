<?php

namespace App\Jobs\Order;

use App\Mail\Customer\OrderConfirmMail;
use App\Models\Order\Order;
use App\Services\Invoice\InvoiceService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

class OrderConfirmJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public array $backoff = [60, 300, 600];

    /**
     * Create a new job instance.
     */
    public function __construct(protected Order $order)
    {
        //
    }

    /**
     * Email the customer the order confirmation with the invoice PDF attached. The PDF is the
     * same one the invoice download serves (InvoiceService::pdf), with the confirmation logo.
     */
    public function handle(InvoiceService $invoices): void
    {
        $order = $this->order->load('contact');

        $pdf = $invoices->pdf($order, config('services.invoice.confirm_logo_url', 'https://salamat-innovation.s3.ap-south-1.amazonaws.com/575/TEKZO-Logo-1000x500.png'));

        $pdfData = $pdf->output();

        try {
            Mail::to($order->contact?->email)
                ->send(new OrderConfirmMail($order, null, $pdfData));
        } catch (Throwable $e) {
            Log::error('OrderConfirmJob failed to send invoice mail', [
                'order_id' => $order->id,
                'email' => $order->contact?->email,
                'error' => $e->getMessage(),
            ]);
            throw $e;
        }
    }
}
