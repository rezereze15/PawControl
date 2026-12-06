import { useEffect, useMemo, useRef } from 'react';

function PawPrint({ className, style }) {
    return (<svg className={className} style={style} viewBox="0 0 64 64" fill="currentColor">
      <ellipse cx="14" cy="26" rx="6" ry="8" transform="rotate(-20 14 26)"/>
      <ellipse cx="25" cy="14" rx="6" ry="8.5" transform="rotate(-6 25 14)"/>
      <ellipse cx="39" cy="14" rx="6" ry="8.5" transform="rotate(6 39 14)"/>
      <ellipse cx="50" cy="26" rx="6" ry="8" transform="rotate(20 50 26)"/>
      <path d="M32 30c-9 0-17 9-17 17 0 6 5 9 10 8 3-.5 4.5-2 7-2s4 1.5 7 2c5 1 10-2 10-8 0-8-8-17-17-17z"/>
    </svg>);
}

// Tiny seeded random-number generator (mulberry32): same seed → same "random" numbers
// every visit, so the prints look scattered but never jump around between reloads.
function seeded(seed) {
    return () => {
        seed = (seed + 0x6d2b79f5) | 0;
        let t = Math.imul(seed ^ (seed >>> 15), 1 | seed);
        t = (t + Math.imul(t ^ (t >>> 7), 61 | t)) ^ t;
        return ((t ^ (t >>> 14)) >>> 0) / 4294967296;
    };
}

// Scattered paw prints: one per horizontal band so they spread evenly down the area,
// mostly near the left/right edges so they stay away from the text. Navy prints are
// very faint; gold ones slightly stronger (same as the original hero prints).
function makePrints(count) {
    const random = seeded(1118);
    return Array.from({ length: count }, (_, i) => {
        const gold = random() < 0.35;
        const side = random();
        const left = side < 0.4 ? 2 + random() * 22 : side < 0.8 ? 74 + random() * 22 : 30 + random() * 36;
        return {
            top: `${((i + random()) / count) * 100}%`,
            left: `${left}%`,
            width: 34 + Math.round(random() * 50),
            rotate: `${Math.round(random() * 60 - 30)}deg`,
            color: gold ? '#f28b37' : '#19043f',
            opacity: gold ? 0.1 : 0.05,
            hideOnPhone: random() < 0.5,
        };
    });
}

// Slow-drifting glows down the page, violet and gold alternating.
// The first two are the original hero glows.
const GLOWS = [
    { className: '-top-[260px] -left-[220px] size-[760px] bg-[radial-gradient(closest-side,rgb(69_25_154/0.14),rgb(69_25_154/0.05)_55%,transparent)] max-[900px]:size-[520px]', duration: 22000 },
    { className: 'top-[60px] -right-[180px] size-[900px] bg-[radial-gradient(closest-side,rgb(255_187_80/0.30),rgb(242_139_55/0.10)_50%,transparent)] max-[900px]:-right-[240px] max-[900px]:size-[600px]', duration: 26000 },
    { className: 'top-[32%] -right-[260px] size-[820px] bg-[radial-gradient(closest-side,rgb(69_25_154/0.12),rgb(69_25_154/0.04)_55%,transparent)] max-[900px]:size-[540px]', duration: 24000 },
    { className: 'top-[55%] -left-[260px] size-[820px] bg-[radial-gradient(closest-side,rgb(255_187_80/0.24),rgb(242_139_55/0.08)_50%,transparent)] max-[900px]:size-[540px]', duration: 28000 },
    { className: 'top-[78%] -right-[200px] size-[760px] bg-[radial-gradient(closest-side,rgb(69_25_154/0.12),rgb(69_25_154/0.04)_55%,transparent)] max-[900px]:size-[520px]', duration: 23000 },
];

const DRIFT = [{ transform: 'translate3d(0, 0, 0)' }, { transform: 'translate3d(40px, 28px, 0)' }];
const EASE_IN_OUT = 'cubic-bezier(0.77, 0, 0.175, 1)';

/**
 * Decorative background: violet + gold glows, a faded dot grid near the top, and paw prints
 * scattered all the way down. Used by the landing page.
 * `printCount`: how many paw prints (use fewer for shorter areas).
 * Place inside a `relative` + `overflow-clip` parent, before the content.
 */
export default function PawBackdrop({ printCount = 28 }) {
    const glows = useRef([]);
    const prints = useMemo(() => makePrints(printCount), [printCount]);

    // Very slow ambient drift of the glows (transform only, so it stays on the GPU).
    // Neighbouring glows drift in opposite directions. Skipped when the user prefers reduced motion.
    useEffect(() => {
        if (window.matchMedia?.('(prefers-reduced-motion: reduce)').matches) return undefined;
        const animations = glows.current.map((glow, index) => glow?.animate(DRIFT, {
            duration: GLOWS[index].duration,
            easing: EASE_IN_OUT,
            iterations: Infinity,
            direction: index % 2 ? 'alternate-reverse' : 'alternate',
        }));
        return () => animations.forEach((animation) => animation?.cancel());
    }, []);

    return (<div className="pointer-events-none absolute inset-0 z-0" aria-hidden="true">
      {GLOWS.map((glow, index) => (<div key={glow.className} ref={(element) => { glows.current[index] = element; }} className={`absolute rounded-full will-change-transform ${glow.className}`}/>))}
      <div className="absolute inset-x-0 top-0 h-[1000px] bg-[radial-gradient(rgb(25_4_63/0.16)_1.2px,transparent_1.4px)] bg-size-[28px_28px] opacity-55 [mask-image:radial-gradient(ellipse_70%_55%_at_30%_30%,#000_0%,transparent_75%)] max-[640px]:[mask-image:radial-gradient(ellipse_90%_40%_at_50%_20%,#000_0%,transparent_75%)]"/>
      {prints.map((print) => (<PawPrint key={`${print.top}-${print.left}`} className={`absolute ${print.hideOnPhone ? 'max-[640px]:hidden' : ''}`} style={{ top: print.top, left: print.left, width: print.width, rotate: print.rotate, color: print.color, opacity: print.opacity }}/>))}
    </div>);
}
