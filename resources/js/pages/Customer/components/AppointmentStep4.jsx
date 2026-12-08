import { useEffect, useState } from "react";
import { usePage } from "@inertiajs/react";
import { qrCode } from "../../shared/dashboard/assets";
import AppointmentWizardNav from "./AppointmentWizardNav";

const TERMS = [
    "The down payment will be deducted from the total service fee.",
    "Appointments will only be confirmed after payment and receipt upload are completed.",
    "You must upload a valid proof of payment (receipt or screenshot) during booking.",
    "The down payment is non-refundable. A refund is only given if the appointment is cancelled because of the clinic or its staff.",
    "Cancellations or no-shows on your part will result in forfeiture of the down payment.",
    "Rescheduling is allowed if requested at least 24 hours before the appointment.",
];

/** Matches Appointment::PAYMENT_METHODS on the server. */
export const PAYMENT_METHODS = [
    ["bank", "Bank payment"],
    ["ewallet", "E-wallet"],
];

/** Images bigger than this are shrunk before upload (also makes the upload faster). */
const SHRINK_ABOVE_BYTES = 1024 * 1024;
const MAX_SIDE_PX = 2000;

/**
 * Re-encodes a photo/screenshot as a JPEG no larger than MAX_SIDE_PX on its long side,
 * lowering quality until it fits `maxBytes`. Returns null if the browser can't read it.
 */
async function shrinkImage(file, maxBytes) {
    let bitmap;
    try {
        bitmap = await createImageBitmap(file);
    } catch {
        return null;
    }
    const scale = Math.min(1, MAX_SIDE_PX / Math.max(bitmap.width, bitmap.height));
    const canvas = document.createElement("canvas");
    canvas.width = Math.round(bitmap.width * scale);
    canvas.height = Math.round(bitmap.height * scale);
    const ctx = canvas.getContext("2d");
    ctx.fillStyle = "#fff"; // transparent PNG areas would turn black in a JPEG
    ctx.fillRect(0, 0, canvas.width, canvas.height);
    ctx.drawImage(bitmap, 0, 0, canvas.width, canvas.height);
    bitmap.close?.();

    let blob = null;
    for (const quality of [0.85, 0.72, 0.6, 0.45]) {
        blob = await new Promise((resolve) => canvas.toBlob(resolve, "image/jpeg", quality));
        if (blob && blob.size <= maxBytes) break;
    }
    if (!blob) return null;
    const name = `${file.name.replace(/\.[^.]+$/, "") || "receipt"}.jpg`;
    return new File([blob], name, { type: "image/jpeg", lastModified: Date.now() });
}

function formatSize(bytes) {
    if (!bytes && bytes !== 0) return "";
    return bytes < 1024 * 1024 ? `${Math.max(1, Math.round(bytes / 1024))} KB` : `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
}

/** Numbered label used for the three things to do on this step. */
function StepLabel({ n, htmlFor, children }) {
    const Tag = htmlFor ? "label" : "p";
    return (<Tag htmlFor={htmlFor} className="mb-2 flex items-center gap-2 text-sm font-bold text-[#1a0a3c]">
      <span className="grid size-5 flex-none place-items-center rounded-full bg-paw-blue text-[11px] font-bold text-white" aria-hidden="true">{n}</span>
      {children}
    </Tag>);
}

function AppointmentStep4({ data, setData, errors, onNext, onBack }) {
    const proof = data.proof_of_down_payment;
    // The server's real upload limit (PHP may allow less than the 5 MB rule).
    const maxBytes = (usePage().props.proofMaxKb ?? 2048) * 1024;
    const [fileError, setFileError] = useState("");
    const [preparing, setPreparing] = useState(false);

    const pickFile = async (file) => {
        setFileError("");
        if (!file) return;
        let chosen = file;
        if (file.type.startsWith("image/") && file.size > Math.min(SHRINK_ABOVE_BYTES, maxBytes)) {
            setPreparing(true);
            chosen = (await shrinkImage(file, maxBytes)) ?? file;
            setPreparing(false);
        }
        if (chosen.size > maxBytes) {
            setData("proof_of_down_payment", null);
            setFileError(`This file is ${formatSize(chosen.size)}, the limit is ${formatSize(maxBytes)}. Please choose a smaller image or a screenshot of the receipt.`);
            return;
        }
        setData("proof_of_down_payment", chosen);
    };
    // Thumbnail for image receipts (PDFs just show the file name).
    const [preview, setPreview] = useState(null);
    useEffect(() => {
        if (!proof || !proof.type?.startsWith("image/")) {
            setPreview(null);
            return undefined;
        }
        const url = URL.createObjectURL(proof);
        setPreview(url);
        return () => URL.revokeObjectURL(url);
    }, [proof]);

    const inp = `w-full min-w-0 flex-1 rounded-lg border bg-white px-3.5 py-2.5 text-sm tabular-nums text-[#1a0a3c] placeholder:text-gray-400 transition-colors focus:outline-none focus:border-paw-blue focus:ring-2 focus:ring-paw-blue/15 ${errors.reference_number ? "border-red-400" : "border-gray-300"}`;
    const error = (field) => errors[field] && <p className="mt-1.5 text-sm text-red-600" role="alert">{errors[field]}</p>;

    return (<div className="flex flex-col gap-6">
      <div className="grid grid-cols-1 items-start gap-6 md:grid-cols-[minmax(0,300px)_minmax(0,1fr)] md:gap-8">
        {/* Pay here: QR first, so phones see it before the form */}
        <section className="relative overflow-hidden rounded-2xl bg-paw-blue p-5 text-white md:sticky md:top-4" aria-labelledby="pay-here-title">
          <div className="pointer-events-none absolute -top-16 -right-12 size-48 rounded-full bg-[radial-gradient(closest-side,rgb(255_187_80/0.25),transparent)]" aria-hidden="true"/>
          <div className="relative flex flex-col items-center gap-4 text-center">
            <div>
              <p id="pay-here-title" className="text-xs font-semibold uppercase tracking-[0.1em] text-[#ffbb50]">Scan to pay</p>
              <p className="mt-1 text-3xl font-extrabold tabular-nums">₱200</p>
              <p className="text-xs text-white/70">Down payment · refundable only if the clinic is at fault</p>
            </div>
            <div className="relative rounded-2xl bg-white p-3 shadow-[0_12px_30px_-12px_rgb(0_0_0/0.5)]">
              <img loading="lazy" src={qrCode} alt="Payment QR code for Big Paw's Clinic (for test only)" className="size-44 object-contain sm:size-48"/>
              <span className="absolute -top-2.5 left-1/2 -translate-x-1/2 rounded-full bg-[#ffbb50] px-2.5 py-0.5 text-[10px] font-extrabold uppercase tracking-[0.08em] whitespace-nowrap text-[#19043f] shadow-sm">
                For test only
              </span>
            </div>
            <p className="text-sm font-bold">Big Paw's Clinic</p>
          </div>
        </section>

        {/* Upload, reference, agreement */}
        <div className="flex min-w-0 flex-col gap-5">
          <section aria-labelledby="payment-details-title">
            <StepLabel n={1}><span id="payment-details-title">Payment details</span> <span className="text-red-500">*</span></StepLabel>
            <div className="grid grid-cols-1 items-start gap-4 lg:grid-cols-2">
              <div className="min-w-0">
                <p className="mb-2 text-xs font-semibold uppercase tracking-[0.06em] text-gray-500">Proof of payment</p>
                {/* The real file input is visually hidden; the whole box is its label. */}
                <label className={`flex cursor-pointer items-center gap-3 rounded-xl border-2 border-dashed px-4 py-3.5 transition-colors focus-within:border-paw-blue hover:border-paw-blue hover:bg-paw-blue-soft/40 has-[:focus-visible]:outline-3 has-[:focus-visible]:outline-offset-2 has-[:focus-visible]:outline-[#ffbb50] ${errors.proof_of_down_payment || fileError ? "border-red-300 bg-red-50/40" : proof ? "border-paw-blue/40 bg-paw-blue-soft/40" : "border-gray-300"} ${preparing ? "pointer-events-none opacity-70" : ""}`} aria-busy={preparing}>
                  <input type="file" className="sr-only" accept=".jpg,.jpeg,.png,.pdf" required disabled={preparing} onChange={(event) => {
                    const file = event.target.files?.[0] ?? null;
                    event.target.value = ""; // lets the same file be picked again after an error
                    pickFile(file);
                }}/>
                  {preview ? (<img src={preview} alt="" className="paw-pop size-12 flex-none rounded-lg object-cover ring-1 ring-black/5"/>) : (<span className={`grid size-12 flex-none place-items-center rounded-lg ${proof ? "bg-paw-blue text-white" : "bg-white text-paw-blue shadow-sm"}`}>
                      <svg className="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" aria-hidden="true">
                        {proof ? <path d="M5 12l4 4 10-10" strokeLinecap="round" strokeLinejoin="round"/> : <path d="M12 16V4m0 0l-4 4m4-4l4 4M5 20h14" strokeLinecap="round" strokeLinejoin="round"/>}
                      </svg>
                    </span>)}
                  <span className="min-w-0 flex-1">
                    <span className="block truncate text-sm font-semibold text-[#1a0a3c]">{preparing ? "Preparing image…" : proof ? proof.name : "Upload receipt or screenshot"}</span>
                    <span className="block text-xs text-gray-500">{preparing ? "Making it smaller so it uploads reliably" : proof ? `${formatSize(proof.size)} · Tap to change` : `JPG, PNG or PDF · up to ${formatSize(maxBytes)}`}</span>
                  </span>
                  {!proof && <span className="hidden flex-none rounded-full border border-paw-blue/30 px-3 py-1 text-xs font-semibold text-paw-blue sm:inline">Browse</span>}
                </label>
                {fileError ? <p className="mt-1.5 text-sm text-red-600" role="alert">{fileError}</p> : error("proof_of_down_payment")}
              </div>

              <div className="min-w-0">
                <label htmlFor="payment-reference" className="mb-2 block text-xs font-semibold uppercase tracking-[0.06em] text-gray-500">Payment reference number</label>
                <div className="flex gap-2">
                  <select aria-label="Payment method" required value={data.payment_method ?? ""} onChange={(event) => setData("payment_method", event.target.value)} className={`w-auto flex-none cursor-pointer rounded-lg border bg-white px-2.5 py-2.5 text-sm text-[#1a0a3c] transition-colors focus:outline-none focus:border-paw-blue focus:ring-2 focus:ring-paw-blue/15 ${errors.payment_method ? "border-red-400" : "border-gray-300"} ${data.payment_method ? "" : "text-gray-400"}`}>
                    <option value="" disabled>Paid via…</option>
                    {PAYMENT_METHODS.map(([value, label]) => <option key={value} value={value} className="text-[#1a0a3c]">{label}</option>)}
                  </select>
                  <input id="payment-reference" className={inp} type="text" inputMode="numeric" autoComplete="off" maxLength={20} required value={data.reference_number} onChange={(event) => setData("reference_number", event.target.value)} placeholder="e.g. 1234567890123"/>
                </div>
                {errors.payment_method || errors.reference_number ? (<>{error("payment_method")}{error("reference_number")}</>) : <p className="mt-1.5 text-xs text-gray-500">Choose how you paid, then enter the reference number (digits only) from your receipt.</p>}
              </div>
            </div>
          </section>

          <div>
            <StepLabel n={2}>Review and agree <span className="text-red-500">*</span></StepLabel>
            <ul className="flex flex-col gap-2 rounded-xl bg-gray-50 p-4 text-sm text-gray-600">
              {TERMS.map((term) => (<li key={term} className="flex items-start gap-2.5">
                  <svg className="mt-0.5 size-4 flex-none text-paw-blue/70" viewBox="0 0 20 20" fill="none" stroke="currentColor" strokeWidth="2" aria-hidden="true"><circle cx="10" cy="10" r="7.5"/><path d="M10 9v4.5M10 6.5v.01" strokeLinecap="round"/></svg>
                  <span>{term}</span>
                </li>))}
            </ul>
            <label className={`mt-3 flex cursor-pointer items-start gap-3 rounded-xl border-2 p-4 text-sm text-[#1a0a3c] transition-colors has-[:focus-visible]:outline-3 has-[:focus-visible]:outline-offset-2 has-[:focus-visible]:outline-[#ffbb50] ${data.terms_accepted ? "border-paw-blue bg-paw-blue-soft" : errors.terms_accepted ? "border-red-300" : "border-gray-200 hover:border-paw-blue/50"}`}>
              <input type="checkbox" checked={data.terms_accepted} onChange={(event) => setData("terms_accepted", event.target.checked)} className="mt-0.5 size-4 flex-shrink-0 cursor-pointer accent-[#19043f]"/>
              <span>
                By checking and booking an appointment, you agree to pay a{" "}
                <strong>₱200 down payment</strong> to secure your slot. It is
                non-refundable unless the clinic or its staff is at fault.
              </span>
            </label>
            {error("terms_accepted")}
          </div>
        </div>
      </div>

      <AppointmentWizardNav onBack={onBack} onNext={onNext} nextDisabled={preparing}/>
    </div>);
}
export default AppointmentStep4;
