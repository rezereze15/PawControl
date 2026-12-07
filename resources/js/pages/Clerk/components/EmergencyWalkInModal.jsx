import { useEffect, useRef, useState } from "react";
import { useForm } from "@inertiajs/react";
import { PetAvatar } from "../../shared/dashboard/PetAvatar";
import { formatPetAge } from "../../shared/dashboard/petAge";
import BreedField from "../../shared/dashboard/BreedField";
import { BREED_FIELDS, BREED_MIXED, EMPTY_BREED, validateBreed } from "../../shared/dashboard/petBreed";
import Skeleton from "@/Components/Skeleton";

const input = "w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm text-gray-800 focus:border-[#3b0f8c] focus:outline-none focus:ring-1 focus:ring-[#3b0f8c]";
const heading = "text-sm font-extrabold uppercase tracking-wide text-[#3b0f8c]";
const PHONE = /^\+?[0-9][0-9\s\-()]{6,28}$/;
// A quick shape check only; the server validates the email properly.
const EMAIL = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
const NEW_ACCOUNT_FIELDS = ["walk_in_first_name", "walk_in_last_name", "walk_in_email", "walk_in_owner_phone"];
const PET_FIELDS = ["petName", "species", ...BREED_FIELDS, "sex", "age", "weight"];

const OWNER_OPTIONS = [
    { value: "existing", title: "Already has an account", body: "Find the owner, then pick one of their pets or add a new one." },
    { value: "walk_in", title: "Does not have an account", body: "Create an account for the owner with their name, email and contact number, then add the pet." },
];

function Field({ id, label, required, error, hint, children, className = "" }) {
    return (<div className={className}>
      <label htmlFor={id} className="mb-1 block text-xs font-bold text-[#1a0a3c]">
        {label} {required && <span className="text-red-500">*</span>}
      </label>
      {children}
      {hint && !error && <p className="mt-1 text-[11px] text-gray-400">{hint}</p>}
      {error && <p className="mt-1 text-xs text-red-600" role="alert">{error}</p>}
    </div>);
}

// Instant checks so the clerk sees mistakes before sending.
// The server (StoreEmergencyWalkInRequest) checks everything again.
function validate(data, selectedOwner) {
    const errors = {};
    const isExisting = data.owner_type === "existing";

    if (isExisting && !selectedOwner) {
        errors.owner_id = "Search for and select the pet owner.";
        return errors;
    }
    if (isExisting && (!data.pet_type || (data.pet_type === "existing" && !data.pet_id))) {
        errors.pet_id = "Select one of the owner's pets or add a new pet.";
        return errors;
    }
    if (!isExisting) {
        if (!data.walk_in_first_name.trim()) errors.walk_in_first_name = "The owner's first name is required.";
        if (!data.walk_in_last_name.trim()) errors.walk_in_last_name = "The owner's last name is required.";
        if (!data.walk_in_email.trim()) errors.walk_in_email = "The owner's email is required to create their account.";
        else if (!EMAIL.test(data.walk_in_email.trim())) errors.walk_in_email = "Enter a valid email address.";
        if (!data.walk_in_owner_phone.trim()) errors.walk_in_owner_phone = "The owner's contact number is required.";
        else if (!PHONE.test(data.walk_in_owner_phone.trim())) errors.walk_in_owner_phone = "Enter a valid contact number (digits, spaces, + - and brackets only).";
    }
    if (!isExisting || data.pet_type === "new") {
        if (!data.petName.trim()) errors.petName = "The pet's name is required.";
        if (!data.species) errors.species = "Select the species.";
        if (data.breed_mode === BREED_MIXED) Object.assign(errors, validateBreed(data));
        else if (!data.breed.trim()) errors.breed = "The breed is required (use \"Unknown\" or \"Mixed\" if unsure).";
        if (data.age !== "" && !(Number.isInteger(Number(data.age)) && Number(data.age) >= 0 && Number(data.age) <= 40)) errors.age = "Enter the age in whole years (0–40).";
        if (data.weight !== "" && !(Number(data.weight) >= 0)) errors.weight = "Enter a valid weight in kg.";
    }
    if (!data.notes.trim()) errors.notes = "Describe the emergency or symptoms so the veterinarian can prepare.";
    return errors;
}

/** Search registered pet owner accounts (GET /clerk/emergency/owners). */
function OwnerSearch({ selected, onSelect, error }) {
    const [search, setSearch] = useState("");
    const [results, setResults] = useState([]);
    const [status, setStatus] = useState("idle"); // idle | loading | done | error
    const requestId = useRef(0);

    useEffect(() => {
        const term = search.trim();
        // Also makes any request still in flight stale, so its results are ignored.
        const id = ++requestId.current;
        setResults([]);
        if (term.length < 2) {
            setStatus("idle");
            return undefined;
        }
        setStatus("loading");
        const timer = setTimeout(async () => {
            try {
                const response = await fetch(`/clerk/emergency/owners?search=${encodeURIComponent(term)}`, {
                    headers: { Accept: "application/json", "X-Requested-With": "XMLHttpRequest" },
                    credentials: "same-origin",
                });
                if (!response.ok) throw new Error(String(response.status));
                const body = await response.json();
                if (id === requestId.current) {
                    setResults(body.owners ?? []);
                    setStatus("done");
                }
            } catch {
                if (id === requestId.current) setStatus("error");
            }
        }, 250);
        return () => clearTimeout(timer);
    }, [search]);

    if (selected) {
        return (<div>
          <div className="flex items-center justify-between gap-3 rounded-xl border border-violet-200 bg-violet-50 px-4 py-3">
            <div className="min-w-0">
              <p className="truncate text-sm font-bold text-[#1a0a3c]">{selected.name}</p>
              <p className="truncate text-xs text-gray-500">{[selected.phone, selected.email].filter(Boolean).join(" · ")}</p>
            </div>
            <button type="button" onClick={() => onSelect(null)} className="flex-shrink-0 text-xs font-semibold text-paw-blue hover:underline">Change</button>
          </div>
          {error && <p className="mt-1 text-xs text-red-600" role="alert">{error}</p>}
        </div>);
    }

    return (<div>
      <div className="relative">
        <svg className="pointer-events-none absolute right-3 top-1/2 h-4 w-4 -translate-y-1/2 text-gray-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" aria-hidden="true">
          <circle cx="11" cy="11" r="8"/>
          <path d="M21 21l-4.35-4.35" strokeLinecap="round"/>
        </svg>
        <input id="emergency-owner-search" type="search" className={`${input} pr-9!`}value={search} onChange={(event) => setSearch(event.target.value)} onKeyDown={(event) => event.key === "Enter" && event.preventDefault()} placeholder="Search by name, email, username or phone…" autoComplete="off" autoFocus aria-describedby="emergency-owner-results"/>
      </div>
      <div id="emergency-owner-results" aria-live="polite" className="mt-2">
        {status === "loading" && (<div aria-busy="true">
            <p className="sr-only" role="status">Searching…</p>
            <ul className="divide-y divide-gray-100 rounded-xl border border-gray-200" aria-hidden="true">
              {[0, 1, 2].map((i) => (<li key={i} className="flex items-center justify-between gap-3 px-4 py-3">
                  <span className="flex flex-1 flex-col gap-1.5">
                    <Skeleton className="h-3.5 w-2/5"/>
                    <Skeleton className="h-3 w-3/5"/>
                  </span>
                  <Skeleton className="h-3 w-10"/>
                </li>))}
            </ul>
          </div>)}
        {status === "error" && <p className="text-xs text-red-600">Could not search pet owners. Try again.</p>}
        {status === "done" && results.length === 0 && <p className="text-xs text-gray-500">No pet owner account matches “{search.trim()}”. If they have no account, go back and choose “Does not have an account”.</p>}
        {status !== "loading" && results.length > 0 && (<ul className="max-h-48 divide-y divide-gray-100 overflow-y-auto rounded-xl border border-gray-200">
            {results.map((owner) => (<li key={owner.id}>
                <button type="button" onClick={() => onSelect(owner)} className="flex w-full items-center justify-between gap-3 px-4 py-2.5 text-left hover:bg-violet-50 focus:bg-violet-50 focus:outline-none">
                  <span className="min-w-0">
                    <span className="block truncate text-sm font-semibold text-[#1a0a3c]">{owner.name}</span>
                    <span className="block truncate text-xs text-gray-500">{[owner.phone, owner.email].filter(Boolean).join(" · ")}</span>
                  </span>
                  <span className="flex-shrink-0 text-[11px] text-gray-400">{owner.petCount} {owner.petCount === 1 ? "pet" : "pets"}</span>
                </button>
              </li>))}
          </ul>)}
      </div>
      {error && <p className="mt-1 text-xs text-red-600" role="alert">{error}</p>}
    </div>);
}

/** The selected owner's registered pets (GET /clerk/emergency/owners/{id}/pets), plus "Add new pet". */
function PetPicker({ ownerId, petType, petId, onSelectPet, onAddNew, error }) {
    const [pets, setPets] = useState([]);
    const [status, setStatus] = useState("loading"); // loading | done | error
    const [attempt, setAttempt] = useState(0);

    useEffect(() => {
        const controller = new AbortController();
        fetch(`/clerk/emergency/owners/${ownerId}/pets`, {
            headers: { Accept: "application/json", "X-Requested-With": "XMLHttpRequest" },
            credentials: "same-origin",
            signal: controller.signal,
        })
            .then((response) => {
                if (!response.ok) throw new Error(String(response.status));
                return response.json();
            })
            .then((body) => {
                setPets(body.pets ?? []);
                setStatus("done");
            })
            .catch(() => {
                if (!controller.signal.aborted) setStatus("error");
            });
        return () => controller.abort();
    }, [ownerId, attempt]);

    const retry = () => {
        setStatus("loading");
        setAttempt((n) => n + 1);
    };
    const option = (active) => `flex w-full items-center gap-3 rounded-xl border-2 px-4 py-3 text-left transition focus:outline-none focus:ring-2 focus:ring-violet-300 ${active ? "border-[#3b0f8c] bg-violet-50" : "border-gray-200 hover:border-gray-300"}`;

    return (<div className="flex flex-col gap-3">
      <div aria-live="polite">
        {status === "loading" && <p className="sr-only" role="status">Loading pets…</p>}
        {status === "error" && (<p className="text-xs text-red-600">
            Could not load this owner&apos;s pets. <button type="button" onClick={retry} className="font-semibold underline">Try again</button>
          </p>)}
        {status === "done" && pets.length === 0 && <p className="text-xs text-gray-500">This owner has no registered pets yet. Add a new pet below.</p>}
      </div>
      <div className="grid max-h-72 grid-cols-1 gap-3 overflow-y-auto p-0.5 sm:grid-cols-2" aria-busy={status === "loading"}>
        {status === "loading" && [0, 1].map((i) => (<div key={`skeleton-${i}`} className="flex items-center gap-3 rounded-xl border-2 border-gray-100 px-4 py-3" aria-hidden="true">
            <Skeleton className="size-10 flex-none rounded-full"/>
            <span className="flex flex-1 flex-col gap-1.5">
              <Skeleton className="h-3.5 w-1/2"/>
              <Skeleton className="h-3 w-4/5"/>
            </span>
          </div>))}
        {pets.map((pet) => {
            const active = petType === "existing" && petId === pet.id;
            return (<button key={pet.id} type="button" aria-pressed={active} onClick={() => onSelectPet(pet)} className={option(active)}>
                <PetAvatar name={pet.name} photo={pet.photo} size="sm"/>
                <span className="min-w-0">
                  <span className="block truncate text-sm font-bold text-[#1a0a3c]">{pet.name}</span>
                  <span className="block truncate text-xs text-gray-500">{[pet.species, pet.breed, pet.sex, formatPetAge(pet)].filter(Boolean).join(" · ")}</span>
                </span>
              </button>);
        })}
        <button type="button" aria-pressed={petType === "new"} onClick={onAddNew} className={option(petType === "new")}>
          <span className="flex h-10 w-10 flex-shrink-0 items-center justify-center rounded-full bg-violet-100 text-xl font-bold text-[#3b0f8c]" aria-hidden="true">+</span>
          <span>
            <span className="block text-sm font-bold text-[#1a0a3c]">Add new pet</span>
            <span className="block text-xs text-gray-500">Saved under this owner&apos;s account.</span>
          </span>
        </button>
      </div>
      {error && <p className="text-xs text-red-600" role="alert">{error}</p>}
    </div>);
}

/**
 * Clerk-only: register an emergency walk-in. First asks whether the owner has an account,
 * then collects the owner, the pet and the symptoms. Saving creates a Confirmed emergency
 * visit and its medical record, which go straight to the veterinarians' queue.
 */
export default function EmergencyWalkInModal({ onClose }) {
    const [selectedOwner, setSelectedOwner] = useState(null);
    const form = useForm({
        owner_type: "", // "" while the clerk is still on the account check
        owner_id: "",
        pet_type: "",
        pet_id: "",
        walk_in_first_name: "",
        walk_in_last_name: "",
        walk_in_email: "",
        walk_in_owner_phone: "",
        petName: "",
        species: "",
        ...EMPTY_BREED,
        sex: "",
        age: "",
        weight: "",
        notes: "",
    });

    useEffect(() => {
        const onKeyDown = (event) => event.key === "Escape" && !form.processing && onClose();
        window.addEventListener("keydown", onKeyDown);
        return () => window.removeEventListener("keydown", onKeyDown);
    }, [form.processing, onClose]);

    const set = (field) => (event) => {
        form.setData(field, event.target.value);
        form.clearErrors(field);
    };

    function chooseOwnerType(type) {
        form.setData("owner_type", type);
        form.clearErrors();
    }

    function selectOwner(owner) {
        setSelectedOwner(owner);
        // Another owner means other pets: start the pet choice over.
        form.setData((data) => ({ ...data, owner_id: owner?.id ?? "", pet_type: "", pet_id: "" }));
        form.clearErrors();
    }

    function choosePet(type, id = "") {
        form.setData((data) => ({ ...data, pet_type: type, pet_id: id }));
        form.clearErrors("pet_type", "pet_id", ...PET_FIELDS);
    }

    function submit(event) {
        event.preventDefault();
        if (!form.data.owner_type || form.processing) return;
        const errors = validate(form.data, selectedOwner);
        form.clearErrors();
        if (Object.keys(errors).length > 0) {
            form.setError(errors);
            return;
        }
        form.transform((data) => {
            const payload = { ...data };
            // Send only the fields for the chosen path.
            let unused = ["owner_id", "pet_type", "pet_id"];
            if (data.owner_type === "existing") {
                unused = [...NEW_ACCOUNT_FIELDS, ...(data.pet_type === "existing" ? PET_FIELDS : ["pet_id"])];
            }
            unused.forEach((field) => delete payload[field]);
            return payload;
        });
        form.post("/clerk/emergency", { preserveScroll: true, onSuccess: onClose });
    }

    const ownerType = form.data.owner_type;
    const isExisting = ownerType === "existing";
    const isWalkIn = ownerType === "walk_in";
    const addingPet = isWalkIn || (isExisting && selectedOwner && form.data.pet_type === "new");
    const petChosen = addingPet || (isExisting && selectedOwner && form.data.pet_type === "existing");

    return (<div className="paw-modal-backdrop" onMouseDown={(event) => {
            if (event.target === event.currentTarget && !form.processing) onClose();
        }}>
      <form onSubmit={submit} role="dialog" aria-modal="true" aria-labelledby="emergency-title" className="paw-pet-modal" style={{ width: "min(100%, 680px)" }} noValidate>
        <header className="paw-pet-modal-header">
          <div className="flex items-center gap-3">
            <span className="flex h-10 w-10 flex-shrink-0 items-center justify-center rounded-xl bg-red-100 text-red-600" aria-hidden="true">
              <svg className="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.2"><path d="M12 5v14M5 12h14" strokeLinecap="round"/></svg>
            </span>
            <div>
              <h2 id="emergency-title" className="text-xl font-extrabold text-[#1a0a3c]">Emergency Walk-In</h2>
              <p className="text-xs text-gray-500">Goes straight to the veterinarians&apos; queue — no online booking or payment needed.</p>
            </div>
          </div>
          <button type="button" onClick={onClose} disabled={form.processing} aria-label="Close" className="rounded-xl p-2 text-slate-400 transition hover:bg-slate-100 hover:text-slate-700 focus:outline-none focus:ring-2 focus:ring-violet-500">
            <svg className="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18" strokeLinecap="round"/></svg>
          </button>
        </header>

        <div className="paw-pet-modal-body flex flex-col gap-6">
          {!ownerType && (<section aria-labelledby="emergency-account-heading" className="flex flex-col gap-4">
            <h3 id="emergency-account-heading" className={heading}>Does the pet owner have an account?</h3>
            <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
              {OWNER_OPTIONS.map((option) => (<button key={option.value} type="button" onClick={() => chooseOwnerType(option.value)} className="rounded-xl border-2 border-gray-200 px-5 py-6 text-left transition hover:border-[#3b0f8c] hover:bg-violet-50 focus:outline-none focus:ring-2 focus:ring-violet-300">
                  <span className="block text-base font-bold text-[#1a0a3c]">{option.title}</span>
                  <span className="mt-1 block text-xs text-gray-500">{option.body}</span>
                </button>))}
            </div>
          </section>)}

          {isExisting && (<section aria-labelledby="emergency-owner-heading" className="flex flex-col gap-4">
            <h3 id="emergency-owner-heading" className={heading}>Owner</h3>
            <Field id="emergency-owner-search" label="Pet owner account" required>
              <OwnerSearch selected={selectedOwner} onSelect={selectOwner} error={form.errors.owner_id}/>
            </Field>
          </section>)}

          {isExisting && selectedOwner && (<section aria-labelledby="emergency-pick-heading" className="flex flex-col gap-4">
            <h3 id="emergency-pick-heading" className={heading}>Which pet is this for?</h3>
            <PetPicker key={selectedOwner.id} ownerId={selectedOwner.id} petType={form.data.pet_type} petId={form.data.pet_id} onSelectPet={(pet) => choosePet("existing", pet.id)} onAddNew={() => choosePet("new")} error={form.errors.pet_id || form.errors.pet_type}/>
          </section>)}

          {isWalkIn && (<section aria-labelledby="emergency-owner-heading" className="flex flex-col gap-4">
            <h3 id="emergency-owner-heading" className={heading}>New pet owner account</h3>
            <p className="-mt-2 text-xs text-gray-500">An account is created for the owner when you save. You&apos;ll get their login details to give them; they choose their own password the first time they log in.</p>
            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
              <Field id="emergency-owner-first-name" label="First Name" required error={form.errors.walk_in_first_name}>
                <input id="emergency-owner-first-name" className={input} value={form.data.walk_in_first_name} onChange={set("walk_in_first_name")} maxLength={100} autoComplete="off" autoFocus/>
              </Field>
              <Field id="emergency-owner-last-name" label="Last Name" required error={form.errors.walk_in_last_name}>
                <input id="emergency-owner-last-name" className={input} value={form.data.walk_in_last_name} onChange={set("walk_in_last_name")} maxLength={100} autoComplete="off"/>
              </Field>
              <Field id="emergency-owner-email" label="Email" required error={form.errors.walk_in_email} hint="They can log in with this email or the username we create.">
                <input id="emergency-owner-email" type="email" inputMode="email" className={input} value={form.data.walk_in_email} onChange={set("walk_in_email")} maxLength={255} placeholder="name@example.com" autoComplete="off"/>
              </Field>
              <Field id="emergency-owner-phone" label="Contact Number" required error={form.errors.walk_in_owner_phone}>
                <input id="emergency-owner-phone" type="tel" inputMode="tel" className={input} value={form.data.walk_in_owner_phone} onChange={set("walk_in_owner_phone")} maxLength={30} placeholder="09XX XXX XXXX" autoComplete="off"/>
              </Field>
            </div>
          </section>)}

          {addingPet && (<section aria-labelledby="emergency-pet-heading" className="flex flex-col gap-4">
            <h3 id="emergency-pet-heading" className={heading}>New pet details</h3>
            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
              <Field id="emergency-pet-name" label="Pet Name" required error={form.errors.petName}>
                <input id="emergency-pet-name" className={input} value={form.data.petName} onChange={set("petName")} maxLength={50} autoComplete="off" autoFocus={isExisting}/>
              </Field>
              <Field id="emergency-species" label="Species" required error={form.errors.species}>
                <select id="emergency-species" className={input} value={form.data.species} onChange={set("species")}>
                  <option value="">Select…</option>
                  <option value="Dog">Dog</option>
                  <option value="Cat">Cat</option>
                </select>
              </Field>
              <Field id="emergency-breed" label="Breed" required error={form.errors.breed} className={form.data.breed_mode === BREED_MIXED ? "sm:col-span-2" : ""}>
                <BreedField id="emergency-breed" data={form.data} onChange={(name, value) => { form.setData(name, value); form.clearErrors(name, "breed"); }} errors={form.errors} inputClassName={input} placeholder="e.g. Aspin, Mixed, Unknown"/>
              </Field>
              <Field id="emergency-sex" label="Sex" error={form.errors.sex}>
                <select id="emergency-sex" className={input} value={form.data.sex} onChange={set("sex")}>
                  <option value="">Unknown</option>
                  <option value="Male">Male</option>
                  <option value="Female">Female</option>
                </select>
              </Field>
              <Field id="emergency-age" label="Age (years)" error={form.errors.age} hint="Optional — an estimate is fine.">
                <input id="emergency-age" type="number" inputMode="numeric" min="0" max="40" step="1" className={input} value={form.data.age} onChange={set("age")}/>
              </Field>
              <Field id="emergency-weight" label="Weight (kg)" error={form.errors.weight} hint="Optional.">
                <input id="emergency-weight" type="number" inputMode="decimal" min="0" step="0.01" className={input} value={form.data.weight} onChange={set("weight")}/>
              </Field>
            </div>
          </section>)}

          {petChosen && (<section aria-labelledby="emergency-visit-heading" className="flex flex-col gap-4">
            <h3 id="emergency-visit-heading" className={heading}>Emergency</h3>
            <Field id="emergency-notes" label="Emergency notes / symptoms" required error={form.errors.notes}>
              <textarea id="emergency-notes" rows={3} className={input} value={form.data.notes} onChange={set("notes")} maxLength={1000} placeholder="What happened, symptoms, when they started…"/>
            </Field>
          </section>)}
        </div>

        <footer className="paw-pet-modal-footer">
          {ownerType && <button type="button" onClick={() => chooseOwnerType("")} disabled={form.processing} className="rounded-lg border border-gray-300 px-5 py-2 text-sm font-semibold text-gray-600 hover:bg-gray-50 sm:mr-auto">Back</button>}
          <button type="button" onClick={onClose} disabled={form.processing} className="rounded-lg border border-gray-300 px-5 py-2 text-sm font-semibold text-gray-600 hover:bg-gray-50">Cancel</button>
          {ownerType && (<button type="submit" disabled={form.processing} className="rounded-lg bg-green-700 px-6 py-2 text-sm font-bold text-white hover:bg-green-800 disabled:opacity-60">
            {form.processing ? "Saving…" : "Save & Send to Vet Queue"}
          </button>)}
        </footer>
      </form>
    </div>);
}
