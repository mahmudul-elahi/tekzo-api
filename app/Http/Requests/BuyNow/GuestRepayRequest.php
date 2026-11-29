<?php

declare(strict_types=1);

namespace App\Http\Requests\BuyNow;

use Illuminate\Foundation\Http\FormRequest;

class GuestRepayRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * A guest identifies the order with its invoice number and access token (from the order
     * result link), and picks the gateway to try again with.
     *
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'invoice_number' => ['required', 'string', 'max:50'],
            'token' => ['required', 'string', 'max:64'],
            'payment_method' => ['required', 'in:online,bkash'],
        ];
    }
}
