import { BREED_MAX, BREED_MIXED, BREED_SINGLE, mixedBreed } from "./petBreed";

const MODES = [[BREED_SINGLE, "Single Breed"], [BREED_MIXED, "Mixed Breed"]];
const MIXED_INPUTS = [
    ["primary_breed", "Primary breed", "e.g. Poodle"],
    ["secondary_breed", "Secondary breed", "e.g. Shih Tzu"],
];

/**
 * The pet forms' breed: a Single Breed / Mixed Breed choice, then the same breed input as
 * before (single) or a Primary and Secondary breed (mixed). `onChange(field, value)` sets one
 * form field; `id` goes on the single input, or on the primary breed when mixed, so the
 * form's "Breed" label still points at the first input. Errors on `breed` itself are shown by the form.
 */
export default function BreedField({ id, data, onChange, errors = {}, inputClassName, placeholder, required, describedBy }) {
    const mixed = data.breed_mode === BREED_MIXED;
    const preview = mixed && data.primary_breed.trim() && data.secondary_breed.trim() ? mixedBreed(data.primary_breed, data.secondary_breed) : null;
    const option = (active) => `flex-1 cursor-pointer rounded-lg px-3 py-1.5 text-center text-xs font-bold transition has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-violet-400 ${active ? "bg-white text-[#3b0f8c] shadow-sm" : "text-gray-500 hover:text-gray-700"}`;

    return (<div className="flex flex-col gap-2">
      <div role="radiogroup" aria-label="Breed type" className="flex gap-1 rounded-xl bg-gray-100 p-1">
        {MODES.map(([value, label]) => (<label key={value} className={option(data.breed_mode === value)}>
            <input type="radio" className="sr-only" name={`${id}-mode`} value={value} checked={data.breed_mode === value} onChange={() => onChange("breed_mode", value)}/>
            {label}
          </label>))}
      </div>

      {!mixed ? (<input id={id} className={inputClassName} value={data.breed} onChange={(event) => onChange("breed", event.target.value)} maxLength={BREED_MAX} placeholder={placeholder} required={required} aria-invalid={Boolean(errors.breed)} aria-describedby={describedBy} autoComplete="off"/>) : (<div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
          {MIXED_INPUTS.map(([name, label, hint], index) => {
                const inputId = index === 0 ? id : `${id}-secondary`;
                return (<div key={name}>
                <label htmlFor={inputId} className="mb-1 block text-[11px] font-semibold text-gray-500">{label} <span className="text-red-500">*</span></label>
                <input id={inputId} className={inputClassName} value={data[name]} onChange={(event) => onChange(name, event.target.value)} maxLength={BREED_MAX} placeholder={hint} required={required} aria-invalid={Boolean(errors[name])} aria-describedby={errors[name] ? `${inputId}-error` : undefined} autoComplete="off"/>
                {errors[name] && <p id={`${inputId}-error`} className="mt-1 text-xs font-medium text-red-600" role="alert">{errors[name]}</p>}
              </div>);
            })}
        </div>)}

      {preview && <p className="text-[11px] text-gray-500">Saved as: <span className="font-semibold text-gray-700">{preview}</span></p>}
    </div>);
}
