import { useEffect, useId, useRef, useState } from "react";

/** What to say when there is no reply (GeminiException reasons); a chat can override any. */
const ERRORS = {
    not_configured: "The AI chat is off. Add a GEMINI_API_KEY to the server's .env file to turn it on.",
    busy: "Gemini is busy right now (high demand or the free limit). Try again in a minute.",
    throttled: "That's a lot of questions at once. Wait a minute, then ask again.",
    expired: "Your session expired. Refresh the page, then ask again.",
    failed: "The AI couldn't answer right now. Try again in a moment.",
};

/** Laravel's XSRF-TOKEN cookie, sent back as the CSRF header. */
function xsrfToken() {
    const cookie = document.cookie.split("; ").find((part) => part.startsWith("XSRF-TOKEN="));
    return cookie ? decodeURIComponent(cookie.slice("XSRF-TOKEN=".length)) : "";
}

async function ask(endpoint, extra, messages) {
    const response = await fetch(endpoint, {
        method: "POST",
        headers: {
            Accept: "application/json",
            "Content-Type": "application/json",
            "X-Requested-With": "XMLHttpRequest",
            "X-XSRF-TOKEN": xsrfToken(),
        },
        credentials: "same-origin",
        body: JSON.stringify({ ...extra, messages: messages.map(({ role, text }) => ({ role, text })) }),
    });
    if (response.status === 429) return { status: "error", reason: "throttled" };
    if (response.status === 419) return { status: "error", reason: "expired" };
    if (!response.ok) return { status: "error", reason: "failed" };
    return response.json();
}

const ChatIcon = ({ className = "size-6" }) => (<svg className={className} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
    <path d="M21 12a8 8 0 0 1-11.6 7.1L4 20.5l1.4-4.9A8 8 0 1 1 21 12z"/>
    <path d="M8.5 11h.01M12 11h.01M15.5 11h.01" strokeWidth="2.6"/>
  </svg>);

/**
 * A floating chat with Google Gemini: a button in the bottom-right corner that opens a
 * panel. The conversation stays while the user moves between pages of their dashboard.
 * Used by the clinic owner's "Ask AI" (Owner/components/AiChat), the customers' FAQ
 * chat (Customer/components/FaqChat) and the landing page's FAQ chat
 * (Public/components/LandingFaqChat).
 *
 * @param endpoint     POST URL; it answers {status: "ready", reply} or {status: "error", reason}
 * @param title        the panel's heading
 * @param subtitle     one line under it
 * @param launcher     the floating button's text
 * @param greeting     the first thing shown in an empty chat
 * @param starters     questions to start with, shown in an empty chat
 * @param footnote     small print under the input
 * @param periods      optional [{id, label}]: data periods to choose from, sent as `period`
 * @param errors       optional messages that replace the default ones, by reason
 * @param maxLength    longest question allowed (the server checks it too)
 */
export default function AiChatWidget({ endpoint, title, subtitle, launcher, greeting, starters = [], footnote, placeholder = "Type your question…", periods = null, defaultPeriod = null, errors = {}, maxLength = 2000 }) {
    const ERRORS_SHOWN = { ...ERRORS, ...errors };
    const [open, setOpen] = useState(false);
    const [period, setPeriod] = useState(defaultPeriod);
    const [messages, setMessages] = useState([]);
    const [draft, setDraft] = useState("");
    const [sending, setSending] = useState(false);
    const [error, setError] = useState(null);
    const panelId = useId();
    const listRef = useRef(null);
    const inputRef = useRef(null);
    const launcherRef = useRef(null);

    // Newest message in view; the input ready to type in.
    useEffect(() => {
        listRef.current?.scrollTo({ top: listRef.current.scrollHeight, behavior: "smooth" });
    }, [messages, sending, error]);
    useEffect(() => {
        if (open) inputRef.current?.focus();
    }, [open]);

    const close = () => {
        setOpen(false);
        launcherRef.current?.focus();
    };

    const send = async (text) => {
        const question = text.trim();
        if (!question || sending) return;
        const next = [...messages, { id: crypto.randomUUID(), role: "user", text: question }];
        setMessages(next);
        setDraft("");
        setError(null);
        setSending(true);
        let result;
        try {
            result = await ask(endpoint, periods ? { period } : {}, next);
        } catch {
            result = { status: "error", reason: "failed" };
        }
        if (result.status === "ready") {
            setMessages((current) => [...current, { id: crypto.randomUUID(), role: "model", text: result.reply }]);
        } else {
            // The question stays in the box so it can be sent again.
            setMessages((current) => current.slice(0, -1));
            setDraft(question);
            setError(ERRORS_SHOWN[result.reason] ?? ERRORS_SHOWN.failed);
        }
        setSending(false);
        inputRef.current?.focus();
    };

    const onKeyDown = (event) => {
        if (event.key === "Enter" && !event.shiftKey) {
            event.preventDefault();
            send(draft);
        }
    };

    return (<>
      {/* Panel: grows from the button's corner. */}
      <div id={panelId} role="dialog" aria-label={title} aria-hidden={!open} inert={!open} onKeyDown={(event) => event.key === "Escape" && close()} className={`fixed bottom-24 right-4 z-50 flex h-[min(600px,calc(100vh-8rem))] w-[min(400px,calc(100vw-2rem))] origin-bottom-right flex-col overflow-hidden rounded-2xl border border-[#e3ddf2] bg-white shadow-2xl transition duration-200 ease-out motion-reduce:transition-none sm:right-6 ${open ? "scale-100 opacity-100" : "pointer-events-none scale-95 opacity-0"}`}>
        <div className="flex items-start justify-between gap-3 border-b border-[#f0edf6] px-4 py-3">
          <div className="min-w-0">
            <h2 className="flex items-center gap-2 text-base font-bold text-[#1a0a3c]">
              {title}
              <span className="rounded-full bg-paw-blue-soft px-2 py-0.5 text-[11px] font-bold text-paw-blue">Gemini</span>
            </h2>
            <p className="mt-0.5 text-[11.5px] text-gray-500">{subtitle}</p>
          </div>
          <div className="flex items-center gap-1">
            {messages.length > 0 && (<button type="button" onClick={() => { setMessages([]); setError(null); }} disabled={sending} className="min-h-9 rounded-lg px-2.5 text-xs font-bold text-paw-blue transition-colors hover:bg-paw-blue-soft disabled:opacity-50">
                New chat
              </button>)}
            <button type="button" onClick={close} aria-label="Close chat" className="flex size-9 items-center justify-center rounded-lg text-gray-500 transition-colors hover:bg-paw-blue-soft hover:text-paw-blue">
              <svg className="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg>
            </button>
          </div>
        </div>

        {/* Which numbers the AI reads (the owner's chat only). */}
        {periods && (<div role="group" aria-label="Data period" className="flex flex-wrap gap-1 border-b border-[#f0edf6] px-4 py-2">
          {periods.map((item) => (<button key={item.id} type="button" aria-pressed={period === item.id} onClick={() => setPeriod(item.id)} disabled={sending} className={`min-h-8 rounded-lg px-2.5 text-xs font-bold transition-colors disabled:cursor-wait ${period === item.id ? "bg-paw-blue text-white" : "text-[#3d3553] hover:bg-paw-blue-soft"}`}>
              {item.label}
            </button>))}
        </div>)}

        <div ref={listRef} className="flex flex-1 flex-col gap-3 overflow-y-auto px-4 py-4" aria-live="polite">
          {messages.length === 0 && (<div className="flex flex-col gap-3">
              <p className="text-sm text-[#3d3553]">{greeting}</p>
              <div className="flex flex-col gap-2">
                {starters.map((starter) => (<button key={starter} type="button" onClick={() => send(starter)} disabled={sending} className="rounded-xl border border-[#e3ddf2] px-3 py-2 text-left text-[13px] font-semibold text-paw-blue transition-colors hover:border-paw-blue hover:bg-paw-blue-soft">
                    {starter}
                  </button>))}
              </div>
            </div>)}

          {/* Each new bubble pops in from the corner its tail is on. */}
          {messages.map((message) => (<div key={message.id} className={`max-w-[85%] animate-chat-bubble-in whitespace-pre-line rounded-2xl px-3.5 py-2.5 text-sm motion-reduce:animate-none ${message.role === "user" ? "origin-bottom-right self-end rounded-br-md bg-paw-blue text-white" : "origin-bottom-left self-start rounded-bl-md bg-[#f7f5fc] text-[#1a0a3c]"}`}>
              <span className="sr-only">{message.role === "user" ? "You: " : "AI: "}</span>
              {message.text}
            </div>))}

          {/* "Typing" bubble while waiting for the answer: three dots in a wave. */}
          {sending && (<div className="flex h-10 origin-bottom-left animate-chat-bubble-in items-center gap-1.5 self-start rounded-2xl rounded-bl-md bg-[#f7f5fc] px-4 motion-reduce:animate-none" role="status">
              <span className="sr-only">The AI is typing…</span>
              {[0, 160, 320].map((delay) => (<span key={delay} aria-hidden="true" className="size-2 animate-chat-typing rounded-full bg-paw-blue motion-reduce:animate-chat-typing-fade" style={{ animationDelay: `${delay}ms` }}/>))}
            </div>)}

          {error && <p role="alert" className="rounded-xl bg-[#fff4e0] px-3 py-2 text-[13px] text-[#8a4b00]">{error}</p>}
        </div>

        <form onSubmit={(event) => { event.preventDefault(); send(draft); }} className="flex items-end gap-2 border-t border-[#f0edf6] px-3 py-3">
          <label htmlFor={`${panelId}-input`} className="sr-only">Your question</label>
          <textarea id={`${panelId}-input`} ref={inputRef} rows={1} value={draft} maxLength={maxLength} onChange={(event) => setDraft(event.target.value)} onKeyDown={onKeyDown} placeholder={placeholder} className="max-h-28 min-h-10 flex-1 resize-none rounded-xl border border-gray-300 px-3 py-2 text-sm focus:border-paw-blue focus:outline-none focus:ring-2 focus:ring-violet-200"/>
          <button type="submit" disabled={sending || !draft.trim()} className="min-h-10 rounded-xl bg-paw-blue px-4 text-sm font-bold text-white transition-colors hover:brightness-110 disabled:cursor-not-allowed disabled:opacity-50">
            Send
          </button>
        </form>
        {footnote && <p className="px-4 pb-2 text-[10.5px] text-gray-400">{footnote}</p>}
      </div>

      <button ref={launcherRef} type="button" onClick={() => setOpen((value) => !value)} aria-expanded={open} aria-controls={panelId} className="fixed bottom-6 right-4 z-50 inline-flex min-h-12 items-center gap-2 rounded-full bg-paw-blue px-5 text-sm font-bold text-white shadow-lg transition hover:brightness-110 active:scale-[0.97] focus:outline-none focus-visible:ring-4 focus-visible:ring-violet-300 sm:right-6">
        <ChatIcon className="size-5"/>
        {open ? "Close" : launcher}
      </button>
    </>);
}
