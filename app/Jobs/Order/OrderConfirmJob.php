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

    /** Spread over about four hours, so a mail server or DNS outage doesn't lose the email. */
    public int $tries = 6;

    public array $backoff = [60, 300, 900, 3600, 10800];

    /**
     * Create a new job instance.
     */
    public function __construct(protected Order $order)
    {
        //
    }

    /**
     * Email the customer the order confirmation with the invoice PDF attached. The PDF is the
     * same one the invoice download serves (InvoiceService::pdf).
     */
    public function handle(InvoiceService $invoices): void
    {
        $order = $this->order->load('contact');

        $pdf = $invoices->pdf($order);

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
