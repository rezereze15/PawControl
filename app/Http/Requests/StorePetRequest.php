<?php

namespace App\Http\Requests;

use App\Support\PetBreed;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePetRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role === 'customer';
    }

    protected function prepareForValidation(): void
    {
        $this->merge(PetBreed::prepare($this));
    }

    public function rules(): array
    {
        return [
            'petName' => ['required', 'string', 'max:50'],
            'species' => ['required', Rule::in(['Dog', 'Cat'])],
            ...PetBreed::rules($this),
            'age' => ['nullable', 'integer', 'min:0'],
            'sex' => ['required', Rule::in(['Male', 'Female'])],
            'dateOfBirth' => ['required', 'date', 'before_or_equal:today'],
            'weight' => ['required', 'numeric', 'gt:0', 'max:999999.99'],
            'photo' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return PetBreed::messages($this);
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return PetBreed::attributes();
    }
}
