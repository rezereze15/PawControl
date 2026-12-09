<?php

namespace App\Http\Requests;

use App\Models\Billing;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The receipt as the clerk is about to settle it: line edits, the "Others" line,
 * discount, notes and the receipt reference number. Totals are computed server-side.
 */
class MarkBillingPaidRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // role:clerk on the route
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'items' => ['present', 'array', 'max:100'],
            'items.*.id' => ['required', 'integer'],
            'items.*.description' => ['required', 'string', 'max:255'],
            'items.*.qty' => ['required', 'integer', 'min:0', 'max:100000'],
            'items.*.unitPrice' => ['required', 'numeric', 'min:0', 'max:99999999'],
            // Extra lines the clerk added under "Others" (each becomes a receipt line).
            'others' => ['nullable', 'array', 'max:50'],
            'others.*.description' => ['nullable', 'string', 'max:255'],
            'others.*.qty' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'others.*.unitPrice' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'discount' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'notes' => ['nullable', 'string', 'max:2000'],
            // Required for online payments; ignored for cash.
            'referenceNumber' => ['nullable', 'required_if:paymentMethod,online', 'string', 'max:100'],
            'paymentMethod' => ['required', 'string', Rule::in(array_keys(Billing::PAYMENT_METHODS))],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'items.*.description.required' => 'Every line needs a description.',
            'items.*.qty.min' => 'Quantities cannot be negative.',
            'items.*.unitPrice.min' => 'Prices cannot be negative.',
            'others.*.qty.min' => 'Quantities cannot be negative.',
            'others.*.unitPrice.min' => 'Prices cannot be negative.',
            'discount.min' => 'The discount cannot be negative.',
            'paymentMethod.required' => 'Choose whether the bill was paid by cash or online.',
            'paymentMethod.in' => 'Choose whether the bill was paid by cash or online.',
            'referenceNumber.required_if' => 'Enter the reference number for an online payment.',
        ];
    }
}
