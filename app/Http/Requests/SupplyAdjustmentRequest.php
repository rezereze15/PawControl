<?php

namespace App\Http\Requests;

use App\Models\MedicalSupplyBatch;
use App\Models\SupplyStockMovement;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Adjust one batch: the only way to correct stock by hand. Needs a reason and a note,
 * and is saved in the stock history with the admin's name.
 *  - count_correction: quantity = what is on the shelf now,
 *  - any other reason: quantity = how many to take out.
 */
class SupplyAdjustmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role === 'admin';
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['note' => trim((string) $this->input('note'))]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'reason' => ['required', Rule::in(array_keys(SupplyStockMovement::REASONS))],
            'quantity' => ['required', 'integer', 'min:0', 'max:1000000'],
            'note' => ['required', 'string', 'max:255'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'reason.in' => 'Please choose a reason from the list.',
            'note.required' => 'Write what happened, for the stock history.',
        ];
    }

    /**
     * Checks that need the batch: what's left in it now.
     *
     * @return list<Closure(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            /** @var MedicalSupplyBatch $batch */
            $batch = $this->route('batch');
            $quantity = (int) $this->input('quantity');

            if ($batch->disposed_at !== null) {
                $validator->errors()->add('quantity', 'This batch was already disposed of.');
            } elseif ($this->input('reason') === 'count_correction') {
                if ($quantity === $batch->quantity_left) {
                    $validator->errors()->add('quantity', "That's already the count for this batch.");
                }
            } elseif ($quantity < 1) {
                $validator->errors()->add('quantity', 'Enter at least 1.');
            } elseif ($quantity > $batch->quantity_left) {
                $validator->errors()->add('quantity', "Only {$batch->quantity_left} left in this batch.");
            }
        }];
    }
}
