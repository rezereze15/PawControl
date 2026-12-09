import AiChatWidget from "../../shared/AiChatWidget";

const STARTERS = [
    "How do I book an appointment?",
    "Do I need an account to book?",
    "How much is the down payment?",
    "What services do you offer?",
];

/**
 * Landing page: the FAQ chat for anyone, logged in or not (POST /faq-chat). Same answers
 * and Gemini key as the customers' chat (Customer/components/FaqChat), told the visitor
 * may not have an account yet. Limited per IP on the server.
 */
export default function LandingFaqChat() {
    return (<AiChatWidget
        endpoint="/faq-chat"
        title="Paw Helper"
        subtitle="Answers to common questions about Big Paws and booking."
        launcher="Questions?"
        greeting="Hi! I can help with booking, the down payment, refunds, our services and creating an account. What would you like to know?"
        starters={STARTERS}
        placeholder="Ask a question…"
        footnote="For emergencies, call 0976 239 5079. Not medical advice. Please don't share personal details; questions go to Google Gemini."
        maxLength={1000}
        errors={{
            not_configured: "The help chat isn't available right now. Call 0976 239 5079 or email bigpawsanimalclinic@gmail.com.",
            busy: "The help chat is busy right now. Try again in a minute, or call 0976 239 5079.",
            throttled: "That's a lot of questions. Wait a bit and ask again, or call 0976 239 5079.",
            failed: "Sorry, I couldn't answer right now. Try again, or call 0976 239 5079.",
        }}/>);
}
