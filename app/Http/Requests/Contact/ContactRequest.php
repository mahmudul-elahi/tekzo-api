<?php

declare(strict_types=1);

namespace App\Http\Requests\Contact;

use App\Support\PhoneNumber;
use Illuminate\Foundation\Http\FormRequest;

class ContactRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'max:100'],
            'phone' => ['required', 'regex:'.PhoneNumber::PATTERN],
            'email' => ['nullable', 'email', 'max:100', 'indisposable'],
            'subject' => ['nullable', 'max:190'],
            'message' => ['required', 'string', 'max:10000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'phone.regex' => 'Enter a valid Bangladeshi mobile number (01XXXXXXXXX).',
        ];
    }

    /**
     * Store the number as +8801XXXXXXXXX, however the visitor typed it (01..., 8801..., +8801...).
     * Anything that is not a Bangladeshi mobile number comes back as bare digits and fails the rule.
     */
    protected function prepareForValidation(): void
    {
        if ($this->filled('phone')) {
            $this->merge(['phone' => PhoneNumber::normalize((string) $this->input('phone'))]);
        }
    }
}
