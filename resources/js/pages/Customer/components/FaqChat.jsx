import AiChatWidget from "../../shared/AiChatWidget";

const STARTERS = [
    "How do I book an appointment?",
    "How much is the down payment?",
    "Can I get a refund or reschedule?",
    "What services do you offer?",
];

/**
 * Customer: the FAQ chat (App\Support\CustomerFaqChat). Google Gemini answers frequently
 * asked questions about the clinic and PawControl from the clinic's FAQ, on every page
 * of the customer's dashboard (also while booking).
 */
export default function FaqChat() {
    return (<AiChatWidget
        endpoint="/customer/faq-chat"
        title="Paw Helper"
        subtitle="Answers to common questions about Big Paws and booking."
        launcher="Questions?"
        greeting="Hi! I can help with booking, the down payment, refunds, our services and your account. What would you like to know?"
        starters={STARTERS}
        placeholder="Ask a question…"
        footnote="For emergencies, call 0976 239 5079. Not medical advice. Please don't share personal details; questions go to Google Gemini."
        maxLength={1000}
        errors={{
            not_configured: "The help chat isn't available right now. Call 0976 239 5079 or email bigpawsanimalclinic@gmail.com.",
            busy: "The help chat is busy right now. Try again in a minute, or call 0976 239 5079.",
            failed: "Sorry, I couldn't answer right now. Try again, or call 0976 239 5079.",
        }}/>);
}
