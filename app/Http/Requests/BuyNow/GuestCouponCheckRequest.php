<?php

declare(strict_types=1);

namespace App\Http\Requests\BuyNow;

use App\Services\Cart\CartService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class GuestCouponCheckRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Cart lines are validated like a guest order's, so the quote is priced from the same data.
     * Email and phone are optional; when given, a coupon this customer already used is refused.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = [
            'coupon_code' => ['required', 'string'],
            'email' => ['nullable', 'email', 'max:100'],
            'phone' => ['nullable', 'max:13'],
            'carts' => ['required', 'array'],
            'carts.*.product_id' => ['required', 'exists:products,id'],
            'carts.*.product_variant_id' => ['required', 'exists:product_variants,id'],
            'carts.*.pre_owned_id' => ['nullable', 'exists:pre_owneds,id'],
            'carts.*.quantity' => ['required', 'integer', 'min:1', 'max:'.CartService::MAX_QUANTITY],
        ];

        foreach ($this->input('carts', []) as $i => $cart) {
            $rules["carts.$i.care_id"] = ! empty($cart['pre_owned_id'])
                ? ['nullable', Rule::exists('pre_owned_cares', 'id')->whereNull('deleted_at')]
                : ['nullable', Rule::exists('product_cares', 'id')->whereNull('deleted_at')];
        }

        return $rules;
    }
}
