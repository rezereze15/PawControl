import AiChatWidget from "../../shared/AiChatWidget";

/** The periods the chat can read (SalesReport::PERIODS). */
const PERIODS = [
    { id: "today", label: "Today" },
    { id: "week", label: "This week" },
    { id: "month", label: "This month" },
    { id: "year", label: "This year" },
];

const STARTERS = [
    "How are sales doing this month?",
    "Which service should I promote next?",
    "Which supplies should I reorder soon?",
    "How can I bring back more clients?",
];

/**
 * Clinic owner: "Ask AI", a chat with Google Gemini about the clinic's business
 * (App\Support\AiChat), on every page of the owner's dashboard.
 */
export default function AiChat() {
    return (<AiChatWidget
        endpoint="/owner/ai-chat"
        title="Ask AI"
        subtitle="Answers from the clinic's totals. Check before acting."
        launcher="Ask AI"
        greeting="Hi! Ask me about sales, services, supplies, visits or ideas to grow the clinic."
        starters={STARTERS}
        placeholder="Ask about your clinic…"
        footnote="Don't type clients' personal details. Questions go to Google Gemini."
        periods={PERIODS}
        defaultPeriod="month"/>);
}
