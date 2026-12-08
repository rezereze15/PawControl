import { useState } from "react";

const ERRORS = {
    failed: "The PDF could not be made. Try again in a moment.",
    throttled: "Too many exports. Wait a minute, then try again.",
};

/** The file name the server picked (Content-Disposition), or a fallback. */
function fileNameOf(response) {
    const match = /filename="?([^";]+)"?/i.exec(response.headers.get("Content-Disposition") ?? "");
    return match?.[1] ?? "sales-report.pdf";
}

/**
 * Sales Reports → Export to PDF (OwnerSalesReportPdfController): downloads the period on
 * screen, with every bill paid in it and the total revenue. Fetched rather than linked, so
 * a failure shows a message here instead of leaving the page.
 */
export default function ExportPdfButton({ report, disabled }) {
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState(null);

    const download = async () => {
        if (busy) return;
        setBusy(true);
        setError(null);

        const params = new URLSearchParams({ period: report.period });
        if (report.period === "custom") {
            params.set("from", report.from);
            params.set("to", report.to);
        }

        try {
            const response = await fetch(`/owner/sales-report/pdf?${params}`, {
                headers: { Accept: "application/pdf", "X-Requested-With": "XMLHttpRequest" },
                credentials: "same-origin",
            });
            if (!response.ok) {
                setError(response.status === 429 ? ERRORS.throttled : ERRORS.failed);
                return;
            }

            const url = URL.createObjectURL(await response.blob());
            const link = document.createElement("a");
            link.href = url;
            link.download = fileNameOf(response);
            document.body.appendChild(link);
            link.click();
            link.remove();
            setTimeout(() => URL.revokeObjectURL(url), 1000);
        } catch {
            setError(ERRORS.failed);
        } finally {
            setBusy(false);
        }
    };

    return (<div className="flex flex-col items-end gap-1">
      <button type="button" onClick={download} disabled={disabled || busy} aria-busy={busy} className="inline-flex min-h-12 items-center gap-2 rounded-2xl border border-[#e3ddf2] bg-white px-4 text-[13px] font-bold text-paw-blue transition-colors hover:bg-paw-blue-soft disabled:cursor-wait disabled:opacity-60">
        <svg className="size-4 flex-none" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
          <path d="M12 3v12"/><path d="m7 10 5 5 5-5"/><path d="M5 21h14"/>
        </svg>
        {busy ? "Preparing PDF…" : "Export to PDF"}
      </button>
      {error && <p role="alert" className="text-xs font-semibold text-red-600">{error}</p>}
    </div>);
}
