<?php

namespace App\Support;

use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The pet forms' breed: one typed breed (Single Breed) or two (Mixed Breed), saved in the
 * one `breed` column as "Primary / Secondary Mix". Shared by StorePetRequest and
 * StoreEmergencyWalkInRequest.
 */
final class PetBreed
{
    public const SINGLE = 'single';

    public const MIXED = 'mixed';

    /** Size of pets.breed. */
    public const MAX = 50;

    /** Form-only inputs: never saved as pet columns. */
    public const INPUTS = ['breed_mode', 'primary_breed', 'secondary_breed'];

    public static function mixed(string $primary, string $secondary): string
    {
        return "{$primary} / {$secondary} Mix";
    }

    /**
     * Values to merge before validation: the mode (Single Breed when not sent) and, for a
     * mixed breed, the trimmed two breeds and the `breed` they make together.
     *
     * @return array<string, string|null>
     */
    public static function prepare(FormRequest $request): array
    {
        $mode = $request->input('breed_mode') ?: self::SINGLE;
        if ($mode !== self::MIXED) {
            return ['breed_mode' => $mode];
        }

        $trim = fn (string $key) => is_string($value = $request->input($key)) && trim($value) !== '' ? trim($value) : null;
        $primary = $trim('primary_breed');
        $secondary = $trim('secondary_breed');

        return [
            'breed_mode' => $mode,
            'primary_breed' => $primary,
            'secondary_breed' => $secondary,
            'breed' => $primary && $secondary ? self::mixed($primary, $secondary) : null,
        ];
    }

    /**
     * @param  list<mixed>  $before  rules put in front of each one (e.g. an exclude rule)
     * @return array<string, list<mixed>>
     */
    public static function rules(FormRequest $request, array $before = []): array
    {
        $mixed = $request->input('breed_mode') === self::MIXED;
        $onlyIfMixed = Rule::excludeIf(! $mixed);

        return [
            'breed_mode' => [...$before, 'required', Rule::in([self::SINGLE, self::MIXED])],
            // Mixed: a missing breed is reported on its own field, not again on `breed`.
            'breed' => [
                ...$before,
                Rule::excludeIf($mixed && (! $request->input('primary_breed') || ! $request->input('secondary_breed'))),
                'required', 'string', 'max:'.self::MAX,
            ],
            'primary_breed' => [...$before, $onlyIfMixed, 'required', 'string', 'max:'.self::MAX],
            'secondary_breed' => [
                ...$before, $onlyIfMixed, 'required', 'string', 'max:'.self::MAX,
                function (string $attribute, mixed $value, Closure $fail) use ($request) {
                    if (mb_strtolower((string) $value) === mb_strtolower((string) $request->input('primary_breed'))) {
                        $fail('Choose a secondary breed different from the primary breed.');
                    }
                },
            ],
        ];
    }

    /** @return array<string, string> */
    public static function messages(FormRequest $request): array
    {
        return $request->input('breed_mode') === self::MIXED
            ? ['breed.max' => 'The two breed names are too long together. Shorten them so "Primary / Secondary Mix" fits in '.self::MAX.' characters.']
            : [];
    }

    /** @return array<string, string> */
    public static function attributes(): array
    {
        return ['breed_mode' => 'breed type', 'primary_breed' => 'primary breed', 'secondary_breed' => 'secondary breed'];
    }
}
