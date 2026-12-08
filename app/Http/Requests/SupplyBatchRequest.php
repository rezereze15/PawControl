<?php

namespace App\Http\Requests;

use App\Models\MedicalSupply;
use App\Models\MedicalSupplyBatch;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Add a batch to a supply (POST), or edit a batch's details (PUT): lot number, dates and notes.
 * Amounts are never edited here; they change through usage, Adjust and Dispose.
 */
class SupplyBatchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role === 'admin';
    }

    protected function prepareForValidation(): void
    {
        $this->merge(self::cleaned($this->all()));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $supply = $this->route('supply');
        $batch = $this->route('batch');

        return self::batchRules(
            $supply instanceof MedicalSupply ? $supply->category : null,
            editing: $batch instanceof MedicalSupplyBatch,
            // An opening stock batch's date was never known, so it may stay empty.
            expiryOptional: $batch instanceof MedicalSupplyBatch && $batch->is_opening_stock,
        );
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        $supply = $this->route('supply');

        return self::batchMessages($supply instanceof MedicalSupply ? $supply->category : null);
    }

    /**
     * The new batch, ready for SupplyStock::receive().
     *
     * @return array{quantity: int, expires_on: ?string, received_on: string, lot_number: ?string, notes: ?string}
     */
    public function newBatch(): array
    {
        return self::toBatch($this->validated());
    }

    /**
     * Turns validated batch fields into what SupplyStock::receive() takes: the form sends the
     * quantity as text ("12"), and the rules have already checked it is a whole number.
     *
     * @param  array<string, mixed>  $validated
     * @return array{quantity: int, expires_on: ?string, received_on: string, lot_number: ?string, notes: ?string}
     */
    public static function toBatch(array $validated, string $prefix = ''): array
    {
        $text = fn (string $field): ?string => is_string($validated[$prefix.$field] ?? null) ? $validated[$prefix.$field] : null;

        return [
            'quantity' => (int) $validated[$prefix.'quantity'],
            'expires_on' => $text('expires_on'),
            'received_on' => $text('received_on') ?? MedicalSupplyBatch::clinicToday()->toDateString(),
            'lot_number' => $text('lot_number'),
            'notes' => $text('notes'),
        ];
    }

    /**
     * Rules for one batch. $prefix lets the Add New Supply form send its first batch as
     * batch_quantity, batch_expires_on, ...
     *
     * @return array<string, mixed>
     */
    public static function batchRules(?string $category, string $prefix = '', bool $editing = false, bool $expiryOptional = false): array
    {
        $today = MedicalSupplyBatch::clinicToday()->toDateString();
        $expiryRequired = MedicalSupply::requiresExpiryDate($category) && ! $expiryOptional;

        $rules = [
            $prefix.'lot_number' => ['nullable', 'string', 'max:50'],
            $prefix.'received_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.$today],
            $prefix.'expires_on' => [
                $expiryRequired ? 'required' : 'nullable',
                'date_format:Y-m-d',
                'after_or_equal:'.$prefix.'received_on',
                // A new delivery can't already be expired; an edit may record a past date.
                ...($editing ? [] : ['after_or_equal:'.$today]),
            ],
            $prefix.'notes' => ['nullable', 'string', 'max:255'],
        ];

        if (! $editing) {
            // Whole items only; the max is a sanity limit to catch typos like 1000000000.
            $rules[$prefix.'quantity'] = ['required', 'integer', 'min:1', 'max:1000000'];
        }

        return $rules;
    }

    /** @return array<string, string> */
    public static function batchMessages(?string $category, string $prefix = ''): array
    {
        return [
            $prefix.'expires_on.required' => "An expiration date is required for {$category} supplies.",
            $prefix.'expires_on.after_or_equal' => 'The expiration date can\'t be before the date received or already passed.',
            $prefix.'received_on.before_or_equal' => 'The date received can\'t be in the future.',
            $prefix.'quantity.min' => 'Enter at least 1.',
        ];
    }

    /**
     * Blank text becomes null, so an empty lot number is "none" rather than "".
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public static function cleaned(array $input, string $prefix = ''): array
    {
        $cleaned = [];

        foreach (['lot_number', 'notes', 'expires_on'] as $field) {
            if (array_key_exists($prefix.$field, $input)) {
                $cleaned[$prefix.$field] = trim((string) $input[$prefix.$field]) ?: null;
            }
        }

        return $cleaned;
    }
}
