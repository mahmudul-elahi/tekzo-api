<?php

namespace App\Http\Requests\Checkout;

use App\Support\PhoneNumber;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CheckoutRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'payment_method' => ['required', 'in:cod,online,bkash'],
            'shipping_address_id' => [
                'required',
                Rule::exists('customer_addresses', 'id')->where('contact_id', auth()->guard('customer')->id()),
            ],
            'booking_amount_only' => ['nullable', 'in:0,1'],
            'recipient_name' => ['nullable', 'required_with:recipient_phone', 'string', 'max:150'],
            'recipient_phone' => ['nullable', 'required_with:recipient_name', 'string', 'regex:'.PhoneNumber::PATTERN],
        ];
    }

    /**
     * Who receives this one order, overriding the saved address's recipient. Null when the request names nobody.
     *
     * @return array{name: string, phone: string}|null
     */
    public function recipient(): ?array
    {
        if (! $this->filled('recipient_name')) {
            return null;
        }

        return ['name' => (string) $this->validated('recipient_name'), 'phone' => (string) $this->validated('recipient_phone')];
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('recipient_phone')) && trim($this->input('recipient_phone')) !== '') {
            $this->merge([
                'recipient_phone' => PhoneNumber::normalize($this->input('recipient_phone')),
            ]);
        }
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'recipient_name.required_with' => 'Enter the name of the person receiving the order',
            'recipient_phone.required_with' => 'Enter the phone number of the person receiving the order',
            'recipient_phone.regex' => 'Enter a valid Bangladeshi mobile number for the recipient',
        ];
    }
}
