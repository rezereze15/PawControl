import { useForm, usePage } from "@inertiajs/react";
import { useEffect, useRef, useState } from "react";
import AppointmentStepIndicator from "./AppointmentStepIndicator";
import AppointmentStep1 from "./AppointmentStep1";
import AppointmentStep3 from "./AppointmentStep3";
import AppointmentStep4 from "./AppointmentStep4";
import AppointmentStep5 from "./AppointmentStep5";
import { useAppointmentWizard } from "../hooks/useAppointmentWizard";
import { readBookingDraft, writeBookingDraft } from "../hooks/bookingDraft";

// Steps: 0 owner & pet, 1 date & service, 2 payment (proof upload), 3 review.
const PAYMENT_STEP = 2;
// Bump when the step order changes, so an older saved draft never resumes on the wrong step.
const FLOW_VERSION = 2;
function AppointmentWizard({ owner, pets, onBack, onSuccess }) {
    const userId = usePage().props.auth?.user?.id;
    // Resume a draft saved before a full page reload (see bookingDraft.js). The proof file
    // can't be saved, so never resume past the payment step.
    const [draft] = useState(() => readBookingDraft(userId));
    const { step, next, back, goTo } = useAppointmentWizard(draft?.flow === FLOW_VERSION ? Math.min(draft.step ?? 0, PAYMENT_STEP) : 0);
    const form = useForm({
        ar_first_name: "",
        ar_last_name: "",
        pet_id: "",
        service_type: "",
        notes: "",
        selected_date: "",
        selected_time: "",
        terms_accepted: false,
        payment_method: "",
        reference_number: "",
        ...(draft?.data ?? {}),
        // Default the authorized representative to the owner; a name typed earlier (kept in
        // the draft) wins, only blank fields are filled.
        ar_first_name: draft?.data?.ar_first_name || owner?.first_name || "",
        ar_last_name: draft?.data?.ar_last_name || owner?.last_name || "",
        proof_of_down_payment: null,
    });

    // On a step change, bring the card's top back into view if the user had scrolled past it
    // (on phones "Next" sits far below the step indicator).
    const cardRef = useRef(null);
    const firstStep = useRef(true);
    useEffect(() => {
        if (firstStep.current) {
            firstStep.current = false;
            return;
        }
        const card = cardRef.current;
        if (!card || card.getBoundingClientRect().top >= 0) return;
        const reduce = window.matchMedia?.("(prefers-reduced-motion: reduce)").matches;
        card.scrollIntoView({ behavior: reduce ? "auto" : "smooth", block: "start" });
    }, [step]);

    // Save the wizard's place on every change (everything except the uploaded file).
    useEffect(() => {
        const data = { ...form.data };
        delete data.proof_of_down_payment;
        writeBookingDraft(userId, { open: true, flow: FLOW_VERSION, step, data });
    }, [userId, step, form.data]);
    const setData = (field, value) => {
        form.setData(field, value);
        form.clearErrors(field, "app_date_time");
    };
    const validateOwner = () => {
        let valid = true;

        if (!form.data.ar_first_name.trim()) {
            form.setError("ar_first_name", "The representative first name is required.");
            valid = false;
        } else {
            form.clearErrors("ar_first_name");
        }

        if (!form.data.ar_last_name.trim()) {
            form.setError("ar_last_name", "The representative last name is required.");
            valid = false;
        } else {
            form.clearErrors("ar_last_name");
        }

        if (!form.data.pet_id) {
            form.setError("pet_id", "Please select a pet.");
            valid = false;
        } else {
            form.clearErrors("pet_id");
        }

        if (valid) next();
    };
    const validateAppointmentDetails = () => {
        let valid = true;

        if (!form.data.service_type.trim()) {
            form.setError("service_type", "Please select a service.");
            valid = false;
        } else {
            form.clearErrors("service_type");
        }

        if (!(form.data.notes ?? "").trim()) {
            form.setError("notes", "Please describe your pet's concern.");
            valid = false;
        } else {
            form.clearErrors("notes");
        }

        if (!form.data.selected_date || !form.data.selected_time) {
            form.setError("app_date_time", "Please select an available appointment date and time.");
            valid = false;
        } else {
            form.clearErrors("app_date_time");
        }

        if (valid) next();
    };
    const validatePayment = () => {
        let valid = true;

        if (!form.data.terms_accepted) {
            form.setError("terms_accepted", "Please agree before continuing.");
            valid = false;
        } else {
            form.clearErrors("terms_accepted");
        }

        if (!form.data.payment_method) {
            form.setError("payment_method", "Please choose whether you paid by bank or e-wallet.");
            valid = false;
        } else {
            form.clearErrors("payment_method");
        }

        if (!form.data.reference_number.trim()) {
            form.setError("reference_number", "Please enter your payment reference number.");
            valid = false;
        } else if (!/^\d+$/.test(form.data.reference_number.trim())) {
            form.setError("reference_number", "The reference number must contain digits only.");
            valid = false;
        } else if (form.data.reference_number.trim().length > 20) {
            form.setError("reference_number", "The reference number can be at most 20 digits.");
            valid = false;
        } else {
            form.clearErrors("reference_number");
        }

        if (!form.data.proof_of_down_payment) {
            form.setError("proof_of_down_payment", "Please upload proof of payment.");
            valid = false;
        } else {
            form.clearErrors("proof_of_down_payment");
        }

        if (valid) next();
    };
    const submit = () => {
        if (!form.data.selected_date || !form.data.selected_time) {
            form.setError("app_date_time", "Please select an appointment date and time.");
            goTo(1);
            return;
        }

        // Flag the saved draft as sent. If the page fully reloads before onSuccess runs
        // (e.g. a new build was deployed), the dashboard can tell the booking went through
        // and won't reopen the wizard with an already-used reference number.
        const draftData = { ...form.data };
        delete draftData.proof_of_down_payment;
        writeBookingDraft(userId, { open: true, flow: FLOW_VERSION, step, data: draftData, submitting: true });

        form.transform((data) => ({
            ...data,
            app_date_time: `${data.selected_date}T${data.selected_time}`,
        }));
        form.post("/appointments", {
            forceFormData: true,
            // Only the appointment lists changed: skip reloading the rest of the dashboard.
            only: ["customerAppointments", "incomingAppointment", "upcomingAppointmentCount", "paymentHistory", "flash"],
            onSuccess,
            onError: (errors) => {
                if (errors.ar_first_name || errors.ar_last_name || errors.pet_id) goTo(0);
                else if (errors.app_date_time || errors.service_type || errors.notes) goTo(1);
                else if (errors.terms_accepted || errors.payment_method || errors.reference_number || errors.proof_of_down_payment) goTo(2);
            },
        });
    };

    return (<div className="paw-appointment-flow flex flex-col gap-6">
      {/* Breadcrumb */}
      <div className="flex items-center gap-2 text-sm">
        <button onClick={onBack} className="text-paw-blue font-medium hover:underline flex items-center gap-1">
          <svg className="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.5">
            <path d="M15 18l-6-6 6-6" strokeLinecap="round"/>
          </svg>
          Dashboard
        </button>
        <span className="text-gray-400">›</span>
        <span className="text-gray-600 font-medium">Appointment</span>
      </div>

      {/* Card */}
      <div ref={cardRef} className="paw-appointment-card scroll-mt-4 bg-white rounded-2xl border border-paw-blue/15 p-8 shadow-sm">
        <header className="mb-6">
          <h1 className="text-xl font-extrabold leading-tight text-[#1a0a3c] sm:text-2xl">Make an Appointment</h1>
          <p className="text-sm text-gray-500">Book a visit for your pet in a few simple steps.</p>
        </header>
        <div className="border-t border-gray-100 pt-6">
          <AppointmentStepIndicator current={step} onSelect={goTo}/>
          {/* Keyed by step so each step fades in when it opens. */}
          <div key={step} className="paw-reveal border-t border-gray-100 pt-6">
            {step === 0 && <AppointmentStep1 owner={owner} pets={pets} data={form.data} setData={setData} errors={form.errors} onNext={validateOwner} onCancel={onBack}/>}
            {step === 1 && <AppointmentStep3 data={form.data} setData={setData} errors={form.errors} onNext={validateAppointmentDetails} onBack={back}/>}
            {step === 2 && <AppointmentStep4 data={form.data} setData={setData} errors={form.errors} onNext={validatePayment} onBack={back}/>}
            {step === 3 && <AppointmentStep5 owner={owner} pets={pets} data={form.data} processing={form.processing} onBack={back} onDone={submit} onEdit={goTo}/>}
          </div>
        </div>
      </div>
    </div>);
}
export default AppointmentWizard;
