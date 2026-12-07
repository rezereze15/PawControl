/**
 * Smooth scrolling for the landing page's in-page links (#how-it-works, #services, …).
 *
 * Done here rather than with CSS scroll-behavior so the page always glides to the section,
 * even on devices set to reduce motion (where the browser would otherwise jump straight there).
 */

// Scroll time grows with the distance, within these bounds (ms).
const MIN_MS = 450;
const MAX_MS = 1000;

const easeInOutCubic = (t) => (t < 0.5 ? 4 * t * t * t : 1 - (-2 * t + 2) ** 3 / 2);

let frame = null;
let stopOnUserScroll = null;

function cancel() {
    if (frame) cancelAnimationFrame(frame);
    frame = null;
    if (stopOnUserScroll) {
        ['wheel', 'touchstart', 'keydown'].forEach((type) => window.removeEventListener(type, stopOnUserScroll));
        stopOnUserScroll = null;
    }
}

/** Glide the window to `top` (px). The user scrolling (wheel, touch, keys) takes over. */
export function smoothScrollTo(top) {
    cancel();
    const start = window.scrollY;
    const maxTop = document.documentElement.scrollHeight - window.innerHeight;
    const distance = Math.max(0, Math.min(top, maxTop)) - start;
    if (Math.abs(distance) < 2) return;

    const duration = Math.min(MAX_MS, Math.max(MIN_MS, Math.abs(distance) * 0.5));
    const began = performance.now();

    stopOnUserScroll = cancel;
    ['wheel', 'touchstart', 'keydown'].forEach((type) => window.addEventListener(type, stopOnUserScroll, { passive: true }));

    const step = (now) => {
        const t = Math.min(1, (now - began) / duration);
        // behavior 'instant' overrides any CSS scroll-behavior: smooth, which would fight this.
        window.scrollTo({ top: start + distance * easeInOutCubic(t), behavior: 'instant' });
        if (t < 1) frame = requestAnimationFrame(step);
        else cancel();
    };
    frame = requestAnimationFrame(step);
}

/** Glide to the element with this id ('' = top of the page), landing below the sticky header (its scroll-margin-top). */
export function smoothScrollToId(id) {
    if (!id) {
        smoothScrollTo(0);
        return true;
    }
    const el = document.getElementById(id);
    if (!el) return false;
    const margin = parseFloat(getComputedStyle(el).scrollMarginTop) || 0;
    smoothScrollTo(el.getBoundingClientRect().top + window.scrollY - margin);
    return true;
}

/**
 * Make every same-page link (href="#…") glide instead of jump. Returns a function that undoes it.
 * Ctrl/Cmd/Shift-clicks are left alone so "open in new tab" still works.
 */
export function enableSmoothAnchorLinks() {
    const onClick = (event) => {
        if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
        const link = event.target.closest?.('a[href^="#"]');
        if (!link) return;
        const id = decodeURIComponent(link.getAttribute('href').slice(1));
        if (!smoothScrollToId(id)) return;
        event.preventDefault();
        history.replaceState(history.state, '', id ? `#${id}` : window.location.pathname + window.location.search);
    };
    document.addEventListener('click', onClick);
    return () => {
        document.removeEventListener('click', onClick);
        cancel();
    };
}
