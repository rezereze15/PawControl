import { useState } from "react";
/** Index of the last booking step (Summary); the flow has 4 steps. */
const LAST_STEP = 3;
/** `initialStep` lets a restored booking draft resume where it left off. */
export function useAppointmentWizard(initialStep = 0) {
    const [step, setStep] = useState(() => Math.max(0, Math.min(initialStep, LAST_STEP)));
    const next = () => setStep((current) => Math.min(current + 1, LAST_STEP));
    const back = () => setStep((current) => Math.max(current - 1, 0));
    const goTo = (target) => setStep(Math.max(0, Math.min(target, LAST_STEP)));
    return { step, next, back, goTo };
}
