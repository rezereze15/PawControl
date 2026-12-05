import { useEffect, useMemo, useState } from "react";

function readSeen(key) {
    try {
        const stored = JSON.parse(localStorage.getItem(key));
        return Array.isArray(stored) ? stored.map(String) : null;
    } catch {
        return null;
    }
}

function writeSeen(key, ids) {
    try {
        localStorage.setItem(key, JSON.stringify(ids));
    } catch {
        // Storage full or blocked: the dot just won't be remembered between visits.
    }
}

/**
 * Red-dot helper for a sidebar tab: true when the list holds an item the user hasn't seen.
 * Everything in the list counts as seen while its tab is open (`active`), and on the very
 * first visit, so the dot only marks items that arrived later. Remembered per browser.
 */
export default function useNewItemsDot(storageKey, ids, active) {
    const idKey = ids.map(String).join(",");
    const [seen, setSeen] = useState(() => readSeen(storageKey));

    useEffect(() => {
        if (active || seen === null) {
            const current = idKey ? idKey.split(",") : [];
            setSeen(current);
            writeSeen(storageKey, current);
        }
    }, [storageKey, idKey, active, seen === null]); // eslint-disable-line react-hooks/exhaustive-deps

    return useMemo(() => {
        if (active || seen === null || !idKey) return false;
        const known = new Set(seen);
        return idKey.split(",").some((id) => !known.has(id));
    }, [idKey, seen, active]);
}
