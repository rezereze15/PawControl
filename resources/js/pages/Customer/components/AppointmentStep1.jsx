import { useState } from "react";
import { formatPetAge } from "../../shared/dashboard/petAge";
import AddPetModal from "./AddPetModal";
import AppointmentWizardNav from "./AppointmentWizardNav";
import HintIcon from "./HintIcon";

const icon = {
    phone: <path d="M5 4h4l2 5-2.5 1.5a11 11 0 005 5L15 13l5 2v4a2 2 0 01-2 2A16 16 0 013 6a2 2 0 012-2" strokeLinecap="round" strokeLinejoin="round"/>,
    mail: <><rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 7l9 6 9-6" strokeLinecap="round" strokeLinejoin="round"/></>,
    pin: <><path d="M12 21s-7-6.2-7-11a7 7 0 0114 0c0 4.8-7 11-7 11z" strokeLinejoin="round"/><circle cx="12" cy="10" r="2.5"/></>,
};

/** One read-only owner detail: label + value (shown, not editable). */
function Detail({ label, glyph, value, wide }) {
    return (<div className={`flex min-w-0 items-start gap-2.5 ${wide ? "sm:col-span-2" : ""}`}>
      <svg className="mt-0.5 size-4 flex-none text-[#3b0f8c]" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" aria-hidden="true">{glyph}</svg>
      <div className="min-w-0">
        <p className="text-[11px] font-semibold uppercase tracking-[0.06em] text-gray-400">{label}</p>
        <p className={`break-words text-sm ${value ? "font-semibold text-[#1a0a3c]" : "text-gray-400"}`}>{value || "Not provided"}</p>
      </div>
    </div>);
}

/**
 * Booking step 1: owner details (shown from the account, read-only) with the authorized
 * representative inputs, then the animal signalment (pick the pet for this visit).
 */
function AppointmentStep1({ owner, pets = [], data, setData, errors, onNext, onCancel }) {
    const [showAddPet, setShowAddPet] = useState(false);
    const inp = (field) => `w-full rounded-lg border bg-white px-3.5 py-2.5 text-sm text-[#1a0a3c] placeholder:text-gray-400 transition-colors focus:outline-none focus:border-paw-blue focus:ring-2 focus:ring-paw-blue/15 ${errors[field] ? "border-red-400" : "border-gray-300"}`;
    const fieldError = (field) => errors[field] && <p className="mt-1 text-xs text-red-600" role="alert">{errors[field]}</p>;

    return (<div className="flex flex-col gap-6">
      {showAddPet && <AddPetModal onClose={() => setShowAddPet(false)}/>}

      {/* Owner details: account info (read-only) beside the representative inputs */}
      <section className="flex flex-col gap-4">
        <h3 className="text-xl font-extrabold text-[#1a0a3c]">Owner Details</h3>
        <div className="grid grid-cols-1 items-stretch gap-4 lg:grid-cols-[minmax(0,1.5fr)_minmax(0,1fr)]">
        <div className="flex flex-col gap-4 rounded-2xl border border-gray-200 bg-white p-5">
          <div className="flex items-center gap-3">
            <div className="flex size-11 flex-none items-center justify-center rounded-full bg-paw-blue text-base font-extrabold text-[#ffbb50]">
              {owner?.name?.trim()?.[0]?.toUpperCase() ?? "?"}
            </div>
            <div className="min-w-0">
              <p className="truncate text-base font-extrabold text-[#1a0a3c]">{owner?.name || "Not provided"}</p>
              <p className="text-xs text-gray-500">Pet owner</p>
            </div>
          </div>
          <div className="grid grid-cols-1 gap-4 border-t border-gray-100 pt-4 sm:grid-cols-2">
            <Detail label="Contact number" glyph={icon.phone} value={owner?.phone}/>
            <Detail label="Email" glyph={icon.mail} value={owner?.email}/>
            <Detail label="Address" glyph={icon.pin} value={owner?.address} wide/>
          </div>
        </div>

        <div className="flex flex-col gap-4 rounded-2xl border border-gray-200 bg-gray-50/60 p-5">
          <div>
            <p className="flex items-center text-sm font-bold text-[#1a0a3c]">
              Authorized Representative <span className="ml-1 text-red-500">*</span>
              <HintIcon id="ar-hint" text="If you, the owner, are bringing the pet yourself, enter your own name here."/>
            </p>
            <p className="text-xs text-gray-500">The person bringing the pet to the clinic.</p>
          </div>
          <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-1">
            <div>
              <label htmlFor="ar-first-name" className="mb-1 block text-xs font-semibold text-gray-600">First name</label>
              <input id="ar-first-name" className={inp("ar_first_name")} value={data.ar_first_name} onChange={(event) => setData("ar_first_name", event.target.value)} placeholder="e.g. Juan" autoComplete="given-name"/>
              {fieldError("ar_first_name")}
            </div>
            <div>
              <label htmlFor="ar-last-name" className="mb-1 block text-xs font-semibold text-gray-600">Last name</label>
              <input id="ar-last-name" className={inp("ar_last_name")} value={data.ar_last_name} onChange={(event) => setData("ar_last_name", event.target.value)} placeholder="e.g. Dela Cruz" autoComplete="family-name"/>
              {fieldError("ar_last_name")}
            </div>
          </div>
        </div>
        </div>
      </section>

      {/* Animal signalment */}
      <section className="flex flex-col gap-4 border-t border-gray-100 pt-6">
        <div>
          <h3 className="text-xl font-extrabold text-[#1a0a3c]">Animal Signalment</h3>
          <p className="text-sm text-gray-500">Select the pet for this visit. <span className="text-red-500">*</span></p>
        </div>
        <div className="grid grid-cols-1 gap-3 sm:flex sm:flex-wrap sm:gap-4" role="group" aria-label="Pets">
          {pets.map((pet) => {
            const selected = String(data.pet_id) === String(pet.id);
            return (<button key={pet.id} type="button" onClick={() => setData("pet_id", String(pet.id))} aria-pressed={selected} className={`relative flex w-full cursor-pointer items-center gap-3 rounded-xl border-2 p-4 text-left transition-[border-color,background-color,box-shadow] duration-150 focus-visible:outline-3 focus-visible:outline-offset-2 focus-visible:outline-[#ffbb50] sm:w-60 ${selected
                ? "border-paw-blue bg-paw-blue-soft shadow-[0_8px_18px_-10px_rgb(25_4_63/0.5)]"
                : errors.pet_id ? "border-red-300 bg-white hover:border-paw-blue/50" : "border-gray-200 bg-white hover:border-paw-blue/50 hover:bg-gray-50"}`}>
              <div className={`flex size-14 flex-shrink-0 items-center justify-center overflow-hidden rounded-full bg-paw-blue-soft font-bold text-paw-blue transition-shadow ${selected ? "ring-2 ring-paw-blue ring-offset-2 ring-offset-paw-blue-soft" : ""}`}>
                {pet.photoUrl ? <img loading="lazy" src={pet.photoUrl} alt={`${pet.name} profile`} className="h-full w-full object-cover"/> : (pet.name?.[0] ?? "?")}
              </div>
              <div className="min-w-0 pr-5 text-left">
                <p className="truncate text-sm font-extrabold text-[#1a0a3c]">{pet.name}</p>
                <p className="truncate text-xs text-gray-500">{pet.breed || pet.species || "Pet"}</p>
                <p className="text-xs text-gray-400">{formatPetAge(pet) ?? ""}</p>
              </div>
              {selected && (<span className="paw-pop absolute top-2.5 right-2.5 grid size-5 place-items-center rounded-full bg-paw-blue text-white" aria-hidden="true">
                  <svg className="size-3" viewBox="0 0 20 20" fill="none" stroke="currentColor" strokeWidth="3"><path d="M4 10l4 4 8-8" strokeLinecap="round" strokeLinejoin="round"/></svg>
                </span>)}
            </button>);
          })}
          <button type="button" onClick={() => setShowAddPet(true)} className="group flex w-full cursor-pointer flex-row items-center justify-center gap-3 rounded-xl border-2 border-dashed border-gray-300 p-4 text-paw-blue transition-colors hover:border-paw-blue hover:bg-paw-blue-soft/50 focus-visible:outline-3 focus-visible:outline-offset-2 focus-visible:outline-[#ffbb50] sm:w-40 sm:flex-col sm:gap-2">
            <span className="grid size-10 place-items-center rounded-full bg-paw-blue-soft transition-colors group-hover:bg-paw-blue group-hover:text-white">
              <svg className="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.5" aria-hidden="true">
                <path d="M12 5v14M5 12h14" strokeLinecap="round"/>
              </svg>
            </span>
            <span className="text-xs font-bold">Add new pet</span>
          </button>
        </div>
        {fieldError("pet_id")}
      </section>

      <AppointmentWizardNav backLabel="Cancel" onBack={onCancel} onNext={onNext}/>
    </div>);
}
export default AppointmentStep1;
