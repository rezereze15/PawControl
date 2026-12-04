import { qrCode } from "../../shared/dashboard/assets";
function AppointmentStep4({ data, setData, errors, onNext, onBack }) {
    const inp = `w-full max-w-sm rounded-lg border bg-white px-3.5 py-2.5 text-sm text-[#1a0a3c] placeholder:text-gray-400 transition-colors focus:outline-none focus:border-paw-blue focus:ring-2 focus:ring-paw-blue/15 ${errors.reference_number ? "border-red-400" : "border-gray-300"}`;
    const proof = data.proof_of_down_payment;
    const proofError = errors.proof_of_down_payment && <p className="mt-1 text-sm text-red-600" role="alert">{errors.proof_of_down_payment}</p>;
    const termsError = errors.terms_accepted && <p className="mt-1 text-sm text-red-600" role="alert">{errors.terms_accepted}</p>;
    const referenceError = errors.reference_number && <p className="mt-1 text-sm text-red-600" role="alert">{errors.reference_number}</p>;
    return (<div className="flex flex-col gap-5">
      <div className="grid grid-cols-1 items-start gap-6 md:grid-cols-2 md:gap-8">
        {/* Left: upload + reference first, then the terms, then the agreement checkbox */}
        <div className="flex min-w-0 flex-col gap-4">
          <div>
            <p className="block text-sm font-bold text-[#1a0a3c] mb-2">
              Proof of Payment <span className="text-red-500">*</span>
            </p>
            {/* The real file input is visually hidden; the whole box is its label. */}
            <label className={`flex max-w-sm cursor-pointer items-center gap-3 rounded-xl border-2 border-dashed px-4 py-3 transition-colors focus-within:border-paw-blue hover:border-paw-blue hover:bg-paw-blue-soft/40 ${errors.proof_of_down_payment ? "border-red-300" : proof ? "border-paw-blue/40 bg-paw-blue-soft/30" : "border-gray-300"}`}>
              <input type="file" className="sr-only" accept=".jpg,.jpeg,.png,.pdf" required onChange={(event) => setData("proof_of_down_payment", event.target.files?.[0] ?? null)}/>
              <span className="grid size-10 flex-none place-items-center rounded-full bg-white text-paw-blue shadow-sm">
                <svg className="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" aria-hidden="true">
                  {proof ? <path d="M5 12l4 4 10-10" strokeLinecap="round" strokeLinejoin="round"/> : <path d="M12 16V4m0 0l-4 4m4-4l4 4M5 20h14" strokeLinecap="round" strokeLinejoin="round"/>}
                </svg>
              </span>
              <span className="min-w-0">
                <span className="block truncate text-sm font-semibold text-[#1a0a3c]">{proof ? proof.name : "Upload receipt or screenshot"}</span>
                <span className="block text-xs text-gray-500">{proof ? "Click to change file" : "JPG, PNG or PDF"}</span>
              </span>
            </label>
            {proofError}
          </div>
          <div>
            <label className="block text-sm font-bold text-[#1a0a3c] mb-2">
              Payment Reference Number <span className="text-red-500">*</span>
            </label>
            <input className={inp} type="text" inputMode="numeric" maxLength={255} required value={data.reference_number} onChange={(event) => setData("reference_number", event.target.value)} placeholder="Enter payment reference number"/>
            {referenceError}
          </div>
          <ul className="list-disc space-y-1.5 rounded-xl bg-gray-50 py-3.5 pr-4 pl-8 text-sm text-gray-600">
            <li>
              The down payment will be deducted from the total service fee.
            </li>
            <li>
              Appointments will only be confirmed after payment and receipt
              upload are completed.
            </li>
            <li>
              You must upload a valid proof of payment (receipt or screenshot)
              during booking.
            </li>
            <li>
              Cancellations or no-shows will result in forfeiture of the down
              payment.
            </li>
            <li>
              Rescheduling is allowed if requested at least 24 hours before the
              appointment.
            </li>
          </ul>
          <div>
            <label className="flex items-start gap-3 text-sm text-[#1a0a3c]">
              <input type="checkbox" checked={data.terms_accepted} onChange={(event) => setData("terms_accepted", event.target.checked)} className="mt-1 h-4 w-4 flex-shrink-0 accent-[#3b0f8c]"/>
              <span>
                By checking and booking an appointment, you agree to pay a{" "}
                <strong>₱200 non-refundable down payment</strong> to secure your
                slot.
              </span>
            </label>
            {termsError}
          </div>
        </div>

        {/* Right — QR code */}
        <div className="order-first flex flex-col items-center gap-3 rounded-xl bg-gray-50 py-4 md:order-none md:bg-transparent md:py-0">
          <p className="font-extrabold text-[#1a0a3c] text-lg underline">
            PAY HERE
          </p>
          <div className="flex flex-col items-center px-3 pt-3 pb-2">
            <p className="mb-2 text-center text-sm font-extrabold text-black">Big Paw's Clinic</p>
            <img src={qrCode} alt="Payment QR code" className="h-48 w-48 object-contain"/>
          </div>
        </div>
      </div>

      <div className="flex justify-between pt-2">
        <button onClick={onBack} className="border-2 border-gray-400 text-gray-600 px-6 py-2 rounded-full text-sm font-bold hover:bg-gray-50 transition-colors">
          Back
        </button>
        <button onClick={onNext} className="border-2 border-paw-blue bg-paw-blue text-white px-6 py-2 rounded-full text-sm font-bold hover:bg-paw-blue-dark hover:border-paw-blue-dark transition-colors">
          Next
        </button>
      </div>
    </div>);
}
export default AppointmentStep4;
