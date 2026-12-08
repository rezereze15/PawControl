<?php

namespace App\Http\Requests;

use App\Models\MedicalSupply;
use App\Rules\UniqueNameIgnoringCase;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Add (POST) or edit (PUT) a medical supply from the admin's Manage Medical Supplies page.
 * There is no stock field: stock comes from batches. Adding a supply may include its first
 * batch (first_batch = true, with batch_quantity, batch_expires_on, ...).
 */
class ManagedSupplyRequest extends FormRequest
{
    /** The supply's own fields, as saved on medical_supplies. */
    private const SUPPLY_FIELDS = ['name', 'description', 'category', 'unit_of_measure', 'reorder_level', 'unit_price'];

    public function authorize(): bool
    {
        return $this->user()?->role === 'admin';
    }

    protected function prepareForValidation(): void
    {
        // Remove stray spaces; an empty description is saved as "no description" (null).
        $this->merge([
            'name' => trim((string) $this->input('name')),
            'description' => trim((string) $this->input('description')) ?: null,
            ...SupplyBatchRequest::cleaned($this->all(), 'batch_'),
        ]);
    }

    public function rules(): array
    {
        $supply = $this->route('supply');
        $ignoreId = $supply instanceof MedicalSupply ? $supply->id : null;

        $rules = [
            // "bail" stops at the first failed rule, so the duplicate check only sees a valid name.
            'name' => ['bail', 'required', 'string', 'max:100',
                new UniqueNameIgnoringCase(MedicalSupply::class, $ignoreId, 'A supply with this name already exists.')],
            'description' => ['nullable', 'string', 'max:255'],
            // Only the choices listed in the model, so a made-up category can't be sent.
            'category' => ['required', Rule::in(MedicalSupply::CATEGORIES)],
            'unit_of_measure' => ['required', Rule::in(MedicalSupply::UNITS)],
            // Whole numbers only; the max is a sanity limit to catch typos like 1000000000.
            'reorder_level' => ['required', 'integer', 'min:0', 'max:1000000'],
            'unit_price' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:99999999.99'],
        ];

        if ($supply instanceof MedicalSupply) {
            // Batches are counted in this unit, so it can't change once there are any.
            $rules['unit_of_measure'][] = function (string $attribute, mixed $value, Closure $fail) use ($supply): void {
                if ($value !== $supply->unit_of_measure && $supply->batches()->exists()) {
                    $fail("The unit can't change: this supply's batches are counted in {$supply->unit_of_measure}.");
                }
            };

            return $rules;
        }

        $rules['first_batch'] = ['boolean'];

        if ($this->boolean('first_batch')) {
            $rules += SupplyBatchRequest::batchRules((string) $this->input('category'), 'batch_');
        }

        return $rules;
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'category.in' => 'Please choose a category from the list.',
            'unit_of_measure.in' => 'Please choose a unit from the list.',
            ...SupplyBatchRequest::batchMessages((string) $this->input('category'), 'batch_'),
        ];
    }

    /** @return array<string, mixed> the fields saved on the supply itself */
    public function supplyData(): array
    {
        return $this->safe()->only(self::SUPPLY_FIELDS);
    }

    /** @return array<string, mixed>|null the first batch, without the batch_ prefix, if one was added */
    public function firstBatch(): ?array
    {
        if (! $this->boolean('first_batch')) {
            return null;
        }

        return collect($this->validated())
            ->filter(fn (mixed $value, string $key) => str_starts_with($key, 'batch_'))
            ->mapWithKeys(fn (mixed $value, string $key) => [substr($key, 6) => $value])
            ->all();
    }
}
