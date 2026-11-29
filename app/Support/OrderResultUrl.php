<?php

namespace App\Support;

use App\Models\Order\Order;

/**
 * Storefront URLs the payment gateways send the customer back to. Every link to an order
 * carries its invoice number and access token, so a guest can open the order summary,
 * download the invoice, or retry a failed payment without an account.
 */
class OrderResultUrl
{
    /**
     * `/order/{page}?invoice=…&token=…` plus any flags (e.g. `cancel`), or `/order/{page}` without an order.
     *
     * @param  'successful'|'canceled'|'failed'  $page
     * @param  array<int, string>  $flags  query keys sent without a value
     */
    public static function for(?Order $order, string $page, array $flags = []): string
    {
        $url = config('services.front_base_url').'/order/'.$page;

        if (! $order instanceof Order) {
            return $url;
        }

        $query = http_build_query(['invoice' => $order->invoice_number, 'token' => $order->access_token]);

        foreach ($flags as $flag) {
            $query .= '&'.$flag;
        }

        return $url.'?'.$query;
    }
}
