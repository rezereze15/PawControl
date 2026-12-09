<?php

namespace App\Http\Requests;

use App\Models\Role;
use App\Models\User;
use App\Support\PetBreed;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Clerk-only: register an emergency visit for either an existing pet owner account
 * (owner_type = existing; one of its pets or a new one) or an owner without an account
 * (owner_type = walk_in: a pet owner account is created for them on the spot, with a
 * default password, and always a new pet).
 */
class StoreEmergencyWalkInRequest extends FormRequest
{
    public const OWNER_EXISTING = 'existing';

    /** Owner without an account: one is created for them (see WalkInAccount). */
    public const OWNER_WALK_IN = 'walk_in';

    public const PET_EXISTING = 'existing';

    public const PET_NEW = 'new';

    /** The visit is for a pet already registered under the selected owner. */
    public function usesExistingPet(): bool
    {
        return $this->input('owner_type') === self::OWNER_EXISTING
            && $this->input('pet_type') === self::PET_EXISTING;
    }

    public function createsAccount(): bool
    {
        return $this->input('owner_type') === self::OWNER_WALK_IN;
    }

    /**
     * Whether an account already has this phone number, however either one is written:
     * "0912 345 6789", "+63 912-345-6789" and "639123456789" are the same number.
     */
    public static function phoneBelongsToAnAccount(string $phone): bool
    {
        $digits = preg_replace('/\D/', '', $phone) ?? '';
        // PH mobile numbers: compare the national part, without the leading 0 or 63.
        $national = preg_replace('/\A(?:63|0)(?=9\d{9}\z)/', '', $digits) ?? $digits;
        $variants = array_values(array_unique([$digits, $national, '0'.$national, '63'.$national]));

        // The stored number with its formatting (spaces, dashes, brackets, +) removed.
        $storedDigits = "REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(phone, ' ', ''), '-', ''), '(', ''), ')', ''), '+', '')";

        return User::query()
            ->whereNotNull('phone')
            ->whereIn(DB::raw($storedDigits), $variants)
            ->exists();
    }

    /**
     * The name of an active pet owner account that starts with this first name and ends with
     * this last name, case ignored: "Lean Trias" matches "Lean Trias" and "Lean Abache Trias",
     * not "Angelus Trias". Null when there is none (or a name is missing).
     */
    public static function ownerWithSameName(string $firstName, string $lastName): ?string
    {
        $first = mb_strtolower(strtok(trim($firstName), " \t\n") ?: '');
        $last = mb_strtolower((string) preg_replace('/\s+/', ' ', trim($lastName)));
        if ($first === '' || $last === '') {
            return null;
        }

        $escape = fn (string $text) => str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $text);
        $normalizedName = "LOWER(TRIM(name))";

        $name = User::query()
            ->where('status', User::STATUS_ACTIVE)
            ->whereIn('roleID', Role::query()->where('roleName', Role::CUSTOMER)->select('roleID'))
            ->where(fn ($query) => $query
                ->whereRaw("{$normalizedName} = ?", ["{$first} {$last}"])
                ->orWhere(fn ($query) => $query
                    ->whereRaw("{$normalizedName} LIKE ?", [$escape($first).' %'])
                    ->whereRaw("{$normalizedName} LIKE ?", ['% '.$escape($last)])))
            ->orderBy('id')
            ->value('name');

        return $name === null ? null : (string) $name;
    }

    public function authorize(): bool
    {
        return $this->user()?->role === Role::CLERK;
    }

    protected function prepareForValidation(): void
    {
        $trim = fn (string $key) => ($value = trim((string) $this->input($key))) === '' ? null : $value;

        $this->merge([
            'petName' => $trim('petName'),
            'breed' => $trim('breed'),
            'notes' => $trim('notes'),
            'walk_in_first_name' => $trim('walk_in_first_name'),
            'walk_in_last_name' => $trim('walk_in_last_name'),
            'walk_in_email' => ($email = $trim('walk_in_email')) === null ? null : mb_strtolower($email),
            'walk_in_owner_phone' => $trim('walk_in_owner_phone'),
        ]);
        $this->merge(PetBreed::prepare($this));
    }

    public function rules(): array
    {
        // A registered pet keeps its own details: anything sent for them is dropped.
        $skipIfExistingPet = Rule::excludeIf($this->usesExistingPet());
        // The new account's details: only when one is being created.
        $onlyForNewAccount = Rule::excludeIf(! $this->createsAccount());

        return [
            'pet_type' => [
                Rule::excludeIf($this->input('owner_type') !== self::OWNER_EXISTING),
                'required',
                Rule::in([self::PET_EXISTING, self::PET_NEW]),
            ],
            'pet_id' => [
                Rule::excludeIf(! $this->usesExistingPet()),
                'bail', 'required', 'integer',
                // Only a pet of the selected owner.
                Rule::exists('pets', 'petID')->where('petOwnerID', (int) $this->input('owner_id')),
            ],

            // Same pet fields and limits as the pet owner's "Add Pet" form (StorePetRequest).
            'petName' => [$skipIfExistingPet, 'required', 'string', 'max:50'],
            'species' => [$skipIfExistingPet, 'required', Rule::in(['Dog', 'Cat'])],
            ...PetBreed::rules($this, [$skipIfExistingPet]),
            'sex' => [$skipIfExistingPet, 'nullable', Rule::in(['Male', 'Female'])],
            'age' => [$skipIfExistingPet, 'nullable', 'integer', 'min:0', 'max:40'],
            'weight' => [$skipIfExistingPet, 'nullable', 'numeric', 'min:0', 'max:999999.99'],
            'notes' => ['required', 'string', 'max:1000'],

            'owner_type' => ['required', Rule::in([self::OWNER_EXISTING, self::OWNER_WALK_IN])],
            'owner_id' => [
                Rule::requiredIf($this->input('owner_type') === self::OWNER_EXISTING),
                Rule::prohibitedIf($this->createsAccount()),
                'nullable',
                'integer',
                // Only active pet owner accounts can receive the pet.
                Rule::exists('users', 'id')->where(fn ($query) => $query
                    ->where('status', User::STATUS_ACTIVE)
                    ->whereIn('roleID', Role::query()->where('roleName', Role::CUSTOMER)->select('roleID'))),
            ],

            // Same limits as the register form (RegistrationRules).
            'walk_in_first_name' => [$onlyForNewAccount, 'required', 'string', 'max:100'],
            'walk_in_last_name' => [
                $onlyForNewAccount, 'bail', 'required', 'string', 'max:100',
                // One account per owner: the same first and last name means they already have one.
                function (string $attribute, mixed $value, Closure $fail): void {
                    $existing = self::ownerWithSameName((string) $this->input('walk_in_first_name'), (string) $value);
                    if ($existing !== null) {
                        $fail("A pet owner account already exists under this name ({$existing}). Go back and choose \"Already has an account\".");
                    }
                },
            ],
            'walk_in_email' => [$onlyForNewAccount, 'required', 'string', 'email', 'max:255', 'unique:users,email'],
            'walk_in_owner_phone' => [
                $onlyForNewAccount, 'bail', 'required', 'string', 'max:30', 'regex:/\A\+?[0-9][0-9\s\-()]{6,28}\z/',
                // One account per owner: a number already on an account means they already have one.
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (self::phoneBelongsToAnAccount((string) $value)) {
                        $fail('An account already uses this contact number. Go back and choose "Already has an account".');
                    }
                },
            ],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'petName.required' => "The pet's name is required.",
            'notes.required' => 'Describe the emergency or symptoms so the veterinarian can prepare.',
            'pet_type.required' => "Select one of the owner's pets or add a new pet.",
            'pet_id.required' => "Select one of the owner's pets or add a new pet.",
            'pet_id.exists' => 'Select a pet registered under this owner.',
            'owner_id.required' => 'Search for and select the pet owner.',
            'owner_id.exists' => 'Select an active pet owner account.',
            'walk_in_first_name.required' => "The owner's first name is required.",
            'walk_in_last_name.required' => "The owner's last name is required.",
            'walk_in_email.required' => "The owner's email is required to create their account.",
            'walk_in_email.email' => 'Enter a valid email address.',
            'walk_in_email.unique' => 'An account already uses this email. Go back and choose "Already has an account".',
            'walk_in_owner_phone.required' => "The owner's contact number is required.",
            'walk_in_owner_phone.regex' => 'Enter a valid contact number (digits, spaces, + - and brackets only).',
            ...PetBreed::messages($this),
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'petName' => 'pet name',
            'walk_in_first_name' => 'first name',
            'walk_in_last_name' => 'last name',
            'walk_in_email' => 'email',
            'walk_in_owner_phone' => 'contact number',
            ...PetBreed::attributes(),
        ];
    }
}
