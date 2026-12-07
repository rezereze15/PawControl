/**
 * Single Breed / Mixed Breed in the pet forms. A mixed breed is saved in the pet's one
 * breed field as "Primary / Secondary Mix" (same as App\Support\PetBreed on the server).
 */
export const BREED_SINGLE = "single";
export const BREED_MIXED = "mixed";
export const BREED_MAX = 50;
export const BREED_FIELDS = ["breed_mode", "breed", "primary_breed", "secondary_breed"];

/** Starting values to spread into a pet form's data. */
export const EMPTY_BREED = { breed_mode: BREED_SINGLE, breed: "", primary_breed: "", secondary_breed: "" };

export const mixedBreed = (primary, secondary) => `${primary.trim()} / ${secondary.trim()} Mix`;

/** Instant checks before sending; the server checks everything again. */
export function validateBreed(data) {
    if (data.breed_mode !== BREED_MIXED) {
        return data.breed.trim() ? {} : { breed: "The breed is required." };
    }
    const errors = {};
    const primary = data.primary_breed.trim();
    const secondary = data.secondary_breed.trim();
    if (!primary) errors.primary_breed = "The primary breed is required.";
    if (!secondary) errors.secondary_breed = "The secondary breed is required.";
    else if (primary && primary.toLowerCase() === secondary.toLowerCase()) errors.secondary_breed = "Choose a secondary breed different from the primary breed.";
    else if (primary && mixedBreed(primary, secondary).length > BREED_MAX) errors.breed = `The two breed names are too long together. Shorten them so "Primary / Secondary Mix" fits in ${BREED_MAX} characters.`;
    return errors;
}
