import { useCallback, useEffect, useRef, useState } from "react";
import Skeleton from "@/Components/Skeleton";
import { CARD } from "./salesFormat";

const ICON_PROPS = { width: 18, height: 18, viewBox: "0 0 24 24", fill: "none", stroke: "currentColor", strokeWidth: 2, strokeLinecap: "round", strokeLinejoin: "round", "aria-hidden": true };

/**
 * AiSuggestions::TOPICS: business ideas, never the rules' alerts, so each topic has its own
 * icon and a label, unlike the Smart suggestions.
 */
const TOPICS = {
    pricing: { label: "Pricing", icon: <svg {...ICON_PROPS}><path d="M20.6 13.4 13.4 20.6a2 2 0 0 1-2.8 0L3 13V3h10l7.6 7.6a2 2 0 0 1 0 2.8z"/><path d="M7.5 7.5h.01"/></svg> },
    promo: { label: "Promotion", icon: <svg {...ICON_PROPS}><path d="M3 11v2a1 1 0 0 0 1 1h2l5 4V6L6 10H4a1 1 0 0 0-1 1z"/><path d="M15.5 8.5a5 5 0 0 1 0 7"/><path d="M18.5 5.5a9 9 0 0 1 0 13"/></svg> },
    services: { label: "Services", icon: <svg {...ICON_PROPS}><path d="M12 5v14M5 12h14"/><rect x="3" y="3" width="18" height="18" rx="4"/></svg> },
    retention: { label: "Retention", icon: <svg {...ICON_PROPS}><path d="M20.8 4.6a5.5 5.5 0 0 0-7.8 0L12 5.7l-1-1.1a5.5 5.5 0 0 0-7.8 7.8l1 1.1L12 21l7.8-7.5 1-1.1a5.5 5.5 0 0 0 0-7.8z"/></svg> },
    staffing: { label: "Staffing", icon: <svg {...ICON_PROPS}><circle cx="9" cy="8" r="3.5"/><path d="M2.5 20a6.5 6.5 0 0 1 13 0"/><path d="M19 8v6M16 11h6"/></svg> },
    growth: { label: "Growth", icon: <svg {...ICON_PROPS}><path d="M12 3c3 2 5 5.5 5 9.5L12 21l-5-8.5C7 8.5 9 5 12 3z"/><circle cx="12" cy="10" r="1.5"/></svg> },
};

/** Answers already fetched in this visit, per period, so switching tabs doesn't ask again. */
const answers = new Map();

const keyOf = (report) => [report.period, report.from, report.to].join("|");

/** What to say when there are no suggestions to show (AiSuggestions / GeminiException reasons). */
const MESSAGES = {
    empty: "AI ideas appear once the clinic has paid bills and visits.",
    not_configured: "AI ideas are off. Add a GEMINI_API_KEY to the server's .env file to turn them on.",
    busy: "Gemini is busy right now (high demand or the free limit). Try again in a minute.",
    failed: "AI ideas could not be loaded right now. Try again in a moment.",
    throttled: "Too many refreshes. Wait a minute, then try again.",
};

async function request(report, refresh) {
    const params = new URLSearchParams({ period: report.period });
    if (report.period === "custom") {
        params.set("from", report.from);
        params.set("to", report.to);
    }
    if (refresh) params.set("refresh", "1");

    const response = await fetch(`/owner/ai-suggestions?${params}`, {
        headers: { Accept: "application/json", "X-Requested-With": "XMLHttpRequest" },
        credentials: "same-origin",
    });
    if (response.status === 429) return { status: "error", reason: "throttled", items: [] };
    if (!response.ok) return { status: "error", reason: "failed", items: [] };
    return response.json();
}

/**
 * AI suggestions (App\Support\AiSuggestions): ideas from Google Gemini, based only on this
 * period's totals. Nothing loads until the owner clicks Generate, so opening Sales Reports
 * never waits for (or shares the server with) Gemini. Ideas already generated in this
 * visit show again right away; Refresh asks Gemini for new ones.
 */
export default function AiSuggestions({ report }) {
    const key = keyOf(report);
    const [answer, setAnswer] = useState(() => answers.get(key) ?? null);
    const [loading, setLoading] = useState(false);
    const latest = useRef(key);

    const load = useCallback(async (refresh) => {
        const asked = key;
        latest.current = asked;
        setLoading(true);
        let result;
        try {
            result = await request(report, refresh);
        } catch {
            result = { status: "error", reason: "failed", items: [] };
        }
        if (latest.current !== asked) return;
        // A failed Refresh keeps the suggestions already on screen.
        const previous = answers.get(asked);
        if (result.status === "error" && previous?.status === "ready") {
            setAnswer({ ...previous, refreshError: result.reason });
        } else {
            if (result.status === "ready") answers.set(asked, result);
            setAnswer(result);
        }
        setLoading(false);
    }, [key, report]);

    // Another period: show its ideas if they were generated in this visit, else the Generate prompt.
    useEffect(() => {
        latest.current = key;
        setAnswer(answers.get(key) ?? null);
        setLoading(false);
    }, [key]);

    const items = answer?.items ?? [];
    const message = answer && answer.status !== "ready" ? MESSAGES[answer.status === "empty" ? "empty" : answer.reason] ?? MESSAGES.failed : null;
    // Generate until there are ideas on screen (it may reuse ideas the server already has);
    // after that, Refresh always asks Gemini again.
    const generated = answer?.status === "ready";

    return (<section className={`${CARD} flex min-w-0 flex-col gap-4`} aria-busy={loading}>
      <div className="flex flex-wrap items-start justify-between gap-3">
        <div className="min-w-0">
          <h2 className="flex items-center gap-2 text-base font-bold text-[#1a0a3c]">
            AI business ideas
            <span className="rounded-full bg-paw-blue-soft px-2 py-0.5 text-[11px] font-bold text-paw-blue">Gemini</span>
          </h2>
          <p className="mt-1 text-xs text-gray-500">
            Pricing, promotion and growth ideas from Google Gemini, based on this period&apos;s totals (no pet or customer names are sent). Check them before acting.
          </p>
        </div>
        {answer?.status !== "empty" && (<div className="flex items-center gap-2">
            {answer?.generatedLabel && !loading && <span className="hidden text-xs text-gray-400 sm:inline">Written {answer.generatedLabel}</span>}
            {generated ? (<button type="button" onClick={() => load(true)} disabled={loading} className="inline-flex min-h-10 items-center gap-2 rounded-xl border border-gray-300 bg-white px-4 text-sm font-bold text-paw-blue shadow-sm transition hover:border-paw-blue hover:bg-paw-blue-soft focus:outline-none focus-visible:ring-2 focus-visible:ring-violet-300 disabled:cursor-wait disabled:opacity-70">
                <svg className={`size-4 ${loading ? "animate-spin motion-reduce:animate-none" : ""}`} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.5" aria-hidden="true">
                  <path d="M20 11a8 8 0 0 0-14.7-4.4M4 4v4h4M4 13a8 8 0 0 0 14.7 4.4M20 20v-4h-4" strokeLinecap="round" strokeLinejoin="round"/>
                </svg>
                {loading ? "Thinking…" : "Refresh"}
              </button>) : (<button type="button" onClick={() => load(false)} disabled={loading} className="inline-flex min-h-10 items-center gap-2 rounded-xl bg-paw-blue px-4 text-sm font-bold text-white shadow-sm transition hover:brightness-110 active:scale-[0.97] focus:outline-none focus-visible:ring-2 focus-visible:ring-violet-300 disabled:cursor-wait disabled:opacity-70">
                <svg className={`size-4 ${loading ? "animate-pulse motion-reduce:animate-none" : ""}`} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
                  <path d="M12 3l1.9 5.1L19 10l-5.1 1.9L12 17l-1.9-5.1L5 10l5.1-1.9z"/><path d="M19 15l.8 2.2L22 18l-2.2.8L19 21l-.8-2.2L16 18l2.2-.8z"/>
                </svg>
                {loading ? "Generating…" : "Generate ideas"}
              </button>)}
          </div>)}
      </div>

      {loading && items.length === 0 && (<div className="grid grid-cols-1 gap-4 md:grid-cols-2" role="status">
          <span className="sr-only">Gemini is reading the report…</span>
          {[0, 1, 2, 3].map((row) => (<div key={row} className="flex items-start gap-3">
              <Skeleton className="size-9 flex-none rounded-[10px]"/>
              <div className="flex flex-1 flex-col gap-1.5">
                <Skeleton className="h-3.5 w-4/5"/>
                <Skeleton className="h-3 w-3/5"/>
              </div>
            </div>))}
        </div>)}

      {!answer && !loading && (<p className="rounded-xl bg-[#f7f5fc] px-4 py-6 text-center text-sm text-gray-500">
          Click <span className="font-bold text-paw-blue">Generate ideas</span> to get pricing, promotion and growth ideas for {report.period === "custom" ? "these dates" : "this period"}.
        </p>)}

      {!loading && message && (<p className="rounded-xl bg-[#f7f5fc] px-4 py-6 text-center text-sm text-gray-500">{message}</p>)}

      {answer?.refreshError && !loading && (<p role="status" className="text-[13px] text-[#8a4b00]">{MESSAGES[answer.refreshError] ?? MESSAGES.failed} Showing the last ideas.</p>)}

      {items.length > 0 && (<ul className={`grid grid-cols-1 gap-x-6 gap-y-4 transition-opacity duration-200 md:grid-cols-2 ${loading ? "opacity-50" : "opacity-100"}`}>
          {items.map((suggestion) => {
                const topic = TOPICS[suggestion.topic] ?? TOPICS.growth;
                return (<li key={suggestion.id} className="flex items-start gap-3">
                    <span className="flex size-9 shrink-0 items-center justify-center rounded-[10px] bg-paw-blue-soft text-paw-blue">{topic.icon}</span>
                    <div className="flex min-w-0 flex-col gap-0.5">
                      <p className="text-[11px] font-bold uppercase tracking-wide text-paw-blue">{topic.label}</p>
                      <p className="text-sm font-bold text-[#1a0a3c]">{suggestion.title}</p>
                      {suggestion.detail && <p className="text-[13px] text-[#3d3553]">{suggestion.detail}</p>}
                      {suggestion.basis && <p className="mt-0.5 text-[11.5px] text-gray-500">Based on: {suggestion.basis}</p>}
                    </div>
                  </li>);
            })}
        </ul>)}
    </section>);
}
