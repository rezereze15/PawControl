import { useCallback, useEffect, useRef, useState } from "react";
import { createPortal } from "react-dom";

const ERRORS = {
    failed: "The PDF could not be made. Try again in a moment.",
    throttled: "Too many exports. Wait a minute, then try again.",
};

/** The file name the server picked (Content-Disposition), or a fallback. */
function fileNameOf(response) {
    const match = /filename="?([^";]+)"?/i.exec(response.headers.get("Content-Disposition") ?? "");
    return match?.[1] ?? "sales-report.pdf";
}

/** Saves the previewed PDF (a blob URL) under the server's file name. */
function saveFile(url, fileName) {
    const link = document.createElement("a");
    link.href = url;
    link.download = fileName;
    document.body.appendChild(link);
    link.click();
    link.remove();
}

/** The PDF shown in the browser's own viewer, with Download and Close. */
function PdfPreview({ pdf, onDownload, onClose }) {
    const downloadRef = useRef(null);

    useEffect(() => {
        downloadRef.current?.focus();
        const onKeyDown = (event) => {
            if (event.key === "Escape") onClose();
        };
        document.addEventListener("keydown", onKeyDown);
        const overflow = document.body.style.overflow;
        document.body.style.overflow = "hidden";
        return () => {
            document.removeEventListener("keydown", onKeyDown);
            document.body.style.overflow = overflow;
        };
    }, [onClose]);

    return createPortal(<div className="paw-modal-backdrop" style={{ zIndex: 60 }} onMouseDown={(event) => {
            if (event.target === event.currentTarget) onClose();
        }}>
      <section role="dialog" aria-modal="true" aria-labelledby="pdf-preview-title" className="paw-pet-modal" style={{ width: "min(100%, 960px)", height: "min(90vh, 1000px)", maxHeight: "none" }}>
        <header className="paw-pet-modal-header">
          <div className="min-w-0">
            <h2 id="pdf-preview-title" className="text-lg font-extrabold tracking-tight text-[#1a0a3c]">Preview sales report</h2>
            <p className="truncate text-xs font-semibold text-slate-500">{pdf.fileName}</p>
          </div>
          <button type="button" onClick={onClose} aria-label="Close preview" className="flex size-10 flex-none items-center justify-center rounded-full text-slate-500 transition hover:bg-slate-100 hover:text-slate-700">
            <svg className="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" aria-hidden="true">
              <path d="M6 6l12 12M18 6 6 18"/>
            </svg>
          </button>
        </header>
        <div className="flex-1 bg-slate-100">
          <iframe src={pdf.url} title="Sales report PDF preview" className="block h-full w-full border-0"/>
        </div>
        <footer className="paw-pet-modal-footer">
          <a href={pdf.url} target="_blank" rel="noopener" className="mr-auto text-[13px] font-semibold text-paw-blue hover:underline">
            Open in new tab
          </a>
          <button type="button" onClick={onClose} className="min-h-11 rounded-xl border border-slate-300 bg-white px-4 text-sm font-semibold text-slate-700 shadow-sm transition hover:bg-slate-100">
            Close
          </button>
          <button ref={downloadRef} type="button" onClick={onDownload} className="inline-flex min-h-11 items-center gap-2 rounded-xl bg-paw-blue px-4 text-sm font-bold text-white shadow-sm transition hover:opacity-90">
            <svg className="size-4 flex-none" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
              <path d="M12 3v12"/><path d="m7 10 5 5 5-5"/><path d="M5 21h14"/>
            </svg>
            Download PDF
          </button>
        </footer>
      </section>
    </div>, document.body);
}

/**
 * Sales Reports → Export to PDF (OwnerSalesReportPdfController): makes the PDF of the period
 * on screen, with every bill paid in it and the total revenue, and shows it in a preview
 * first; the file is saved only from the preview's Download button. Fetched rather than
 * linked, so a failure shows a message here instead of leaving the page.
 */
export default function ExportPdfButton({ report, disabled }) {
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState(null);
    const [pdf, setPdf] = useState(null); // { url, fileName } while the preview is open

    const closePreview = useCallback(() => {
        setPdf((current) => {
            if (current) URL.revokeObjectURL(current.url);
            return null;
        });
    }, []);

    // Free the blob if the page goes away with the preview open.
    const pdfRef = useRef(null);
    pdfRef.current = pdf;
    useEffect(() => () => {
        if (pdfRef.current) URL.revokeObjectURL(pdfRef.current.url);
    }, []);

    const preview = async () => {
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

            const blob = await response.blob();
            const file = blob.type === "application/pdf" ? blob : new Blob([blob], { type: "application/pdf" });
            setPdf({ url: URL.createObjectURL(file), fileName: fileNameOf(response) });
        } catch {
            setError(ERRORS.failed);
        } finally {
            setBusy(false);
        }
    };

    const download = () => {
        if (!pdf) return;
        saveFile(pdf.url, pdf.fileName);
        // Let the browser start the save before the blob is freed.
        const { url } = pdf;
        setPdf(null);
        setTimeout(() => URL.revokeObjectURL(url), 1000);
    };

    return (<div className="flex flex-col items-end gap-1">
      <button type="button" onClick={preview} disabled={disabled || busy} aria-busy={busy} aria-haspopup="dialog" className="inline-flex min-h-12 items-center gap-2 rounded-2xl border border-[#e3ddf2] bg-white px-4 text-[13px] font-bold text-paw-blue transition-colors hover:bg-paw-blue-soft disabled:cursor-wait disabled:opacity-60">
        <svg className="size-4 flex-none" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
          <path d="M12 3v12"/><path d="m7 10 5 5 5-5"/><path d="M5 21h14"/>
        </svg>
        {busy ? "Preparing PDF…" : "Export to PDF"}
      </button>
      {error && <p role="alert" className="text-xs font-semibold text-red-600">{error}</p>}
      {pdf && <PdfPreview pdf={pdf} onDownload={download} onClose={closePreview}/>}
    </div>);
}
