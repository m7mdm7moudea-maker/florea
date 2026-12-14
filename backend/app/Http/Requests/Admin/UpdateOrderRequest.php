<?php

namespace App\Http\Requests\Admin;

use App\Support\Email;
use App\Support\Phone;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

class UpdateOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** Every field is optional so a partial PATCH only touches what it sends. */
    public function rules(): array
    {
        return [
            'customer_name' => ['sometimes', 'required', 'string', 'min:2', 'max:80'],
            'phone' => ['sometimes', 'required', 'string', 'max:30', function (string $a, mixed $v, Closure $fail) {
                if (! is_string($v) || Phone::normalize($v) === null) {
                    $fail('رقم الموبايل مش صحيح.');
                }
            }],
            'email' => ['sometimes', 'nullable', ...Email::RULES],
            'governorate' => ['sometimes', 'required', 'string', 'max:60'],
            'address' => ['sometimes', 'nullable', 'string', 'max:500'],
            'due_date' => ['sometimes', 'required', 'date_format:Y-m-d'],
            'rush' => ['sometimes', 'boolean'],
            'shipping_fee' => ['sometimes', 'required', 'integer', 'min:0', 'max:1000000'],
            'discount' => ['sometimes', 'required', 'integer', 'min:0', 'max:1000000'],
            'deposit_due' => ['sometimes', 'required', 'integer', 'min:0', 'max:1000000'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'email.*' => 'الإيميل مش مكتوب صح. صلّحه أو سيبه فاضي.',
            '*.integer' => 'اكتب رقم صحيح (من غير كسور).',
            '*.min' => 'الرقم مايكونش بالسالب.',
        ];
    }
}
