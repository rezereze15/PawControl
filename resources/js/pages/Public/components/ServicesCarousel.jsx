import { useEffect, useRef, useState } from 'react';

// Space between cards, in px.
const GAP = 24;
// Drift speed, in px per second (leftwards).
const DRIFT_SPEED = 40;
// After a drag is let go, the strip coasts and slows by this factor every ~16ms.
const FRICTION = 0.94;
// A pointer has to move this far (px) before it counts as a drag rather than a click.
const DRAG_THRESHOLD = 5;
// A service picked in the header or footer: wait while the page glides down to the section,
// glide the card to the centre, then hold it there (outlined) before the drift carries on.
const PICK_DELAY_MS = 550;
const PICK_HOLD_MS = 3000;
// Share of the remaining distance covered every ~16ms while gliding to a picked card.
const PICK_EASE = 0.09;

// Cards on screen at once, from the width available.
function cardsPerView(width) {
    if (width >= 1200) return 4;
    if (width >= 820) return 3;
    if (width >= 520) return 2;
    return 1;
}

/**
 * The landing page's services as a carousel that drifts slowly to the left forever and can
 * be dragged either way (mouse or finger).
 *
 * The list is drawn several times in a row and the strip's position wraps round by one copy's
 * width, so the loop never ends and never visibly jumps. A requestAnimationFrame loop writes
 * the strip's transform directly, so nothing re-renders while it moves. Letting go of a drag
 * lets it coast to a stop before the drift takes over again; hovering with a mouse holds it still.
 *
 * `picked` ({ name, at }) is a service chosen in the header dropdown or the footer: the strip
 * glides that card to the centre, outlines it, and holds still for a few seconds.
 */
export default function ServicesCarousel({ services = [], icon, picked = null }) {
    const viewport = useRef(null);
    const strip = useRef(null);
    const [width, setWidth] = useState(0);
    const [highlighted, setHighlighted] = useState(null);

    // Live motion state, kept out of React so moving never re-renders.
    // glide: distance still to travel to a picked card; holdUntil: no drift before this time.
    const motion = useRef({ x: 0, velocity: 0, hovered: false, drag: null, glide: 0, holdUntil: 0 });

    const count = services.length;
    const perView = cardsPerView(width);
    const cardWidth = Math.max(0, (width - GAP * (perView - 1)) / perView);
    const setWidthPx = count * (cardWidth + GAP);
    // Enough copies to cover the screen while one copy is scrolled off to the left.
    const copies = setWidthPx > 0 ? Math.max(2, Math.ceil(width / setWidthPx) + 1) : 2;

    useEffect(() => {
        const el = viewport.current;
        if (!el) return undefined;
        const observer = new ResizeObserver(([entry]) => setWidth(entry.contentRect.width));
        observer.observe(el);
        return () => observer.disconnect();
    }, []);

    useEffect(() => {
        if (count === 0 || setWidthPx <= 0) return undefined;
        const state = motion.current;
        let last = performance.now();
        let frame;

        const tick = (now) => {
            // Cap the step so coming back to the tab doesn't make the strip jump.
            const dt = Math.min(now - last, 50);
            last = now;

            if (!state.drag) {
                if (Math.abs(state.glide) > 0.5) {
                    // Gliding to a picked card: cover a share of what's left each frame (eases out).
                    const move = state.glide * (1 - (1 - PICK_EASE) ** (dt / 16));
                    state.x += move;
                    state.glide -= move;
                } else if (Math.abs(state.velocity) > 0.02) {
                    // Coasting after a drag.
                    state.x += state.velocity * dt;
                    state.velocity *= FRICTION ** (dt / 16);
                } else {
                    state.velocity = 0;
                    if (!state.hovered && now >= state.holdUntil) state.x -= (DRIFT_SPEED * dt) / 1000;
                }
            }

            // Wrap into [-one copy, 0) so the loop never runs out.
            state.x = ((state.x % setWidthPx) - setWidthPx) % setWidthPx;
            if (strip.current) strip.current.style.transform = `translate3d(${state.x.toFixed(2)}px,0,0)`;
            frame = requestAnimationFrame(tick);
        };

        frame = requestAnimationFrame(tick);
        return () => cancelAnimationFrame(frame);
    }, [count, setWidthPx]);

    // A service was picked: glide its card to the centre by the shortest way round the loop.
    useEffect(() => {
        if (!picked || setWidthPx <= 0) return undefined;
        const i = services.findIndex((service) => service.name === picked.name);
        if (i < 0) return undefined;
        const state = motion.current;
        setHighlighted(i);
        state.holdUntil = Infinity;

        const start = setTimeout(() => {
            const target = (width - cardWidth) / 2 - i * (cardWidth + GAP);
            let delta = (((target - state.x) % setWidthPx) + setWidthPx) % setWidthPx;
            if (delta > setWidthPx / 2) delta -= setWidthPx;
            state.velocity = 0;
            state.glide = delta;
            state.holdUntil = performance.now() + PICK_HOLD_MS;
        }, PICK_DELAY_MS);
        const clear = setTimeout(() => setHighlighted(null), PICK_DELAY_MS + PICK_HOLD_MS);
        return () => {
            clearTimeout(start);
            clearTimeout(clear);
        };
        // Only a new pick should start this; the sizes are read when it fires.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [picked]);

    if (count === 0) {
        return <p className="text-[17px] text-[#333]">Our services will be listed here soon.</p>;
    }

    const onPointerDown = (event) => {
        if (event.button !== 0) return;
        const state = motion.current;
        state.velocity = 0;
        // Grabbing the strip takes over from any glide or hold.
        state.glide = 0;
        state.holdUntil = 0;
        state.drag = { startX: event.clientX, lastX: event.clientX, lastTime: event.timeStamp, moved: false, id: event.pointerId };
    };

    const onPointerMove = (event) => {
        const drag = motion.current.drag;
        if (!drag || drag.id !== event.pointerId) return;
        if (!drag.moved && Math.abs(event.clientX - drag.startX) < DRAG_THRESHOLD) return;
        if (!drag.moved) {
            drag.moved = true;
            // Keep getting moves even if the pointer leaves the strip.
            event.currentTarget.setPointerCapture(event.pointerId);
        }
        const dx = event.clientX - drag.lastX;
        const dt = Math.max(1, event.timeStamp - drag.lastTime);
        motion.current.x += dx;
        // Smoothed speed, so the coast after letting go matches the flick.
        motion.current.velocity = 0.8 * (dx / dt) + 0.2 * motion.current.velocity;
        drag.lastX = event.clientX;
        drag.lastTime = event.timeStamp;
    };

    const endDrag = (event) => {
        const drag = motion.current.drag;
        if (!drag || drag.id !== event.pointerId) return;
        // A pause before letting go means no coast.
        if (event.timeStamp - drag.lastTime > 80) motion.current.velocity = 0;
        motion.current.drag = null;
    };

    const loop = Array.from({ length: copies }, () => services).flat();

    return (
      // The padding (cancelled by negative margins) leaves room for the cards' shadows and hover glow,
      // which reach ~40px past a card; less than that and the clipping/mask cuts them off.
      // touch-pan-y: the page still scrolls up and down on touch screens; sideways moves drag the strip.
      // The mask fades the cards out at the left and right edges instead of cutting them off.
      <div className="-mx-5 -my-12 cursor-grab touch-pan-y overflow-hidden px-5 py-12 select-none [mask-image:linear-gradient(90deg,transparent,#000_10%,#000_90%,transparent)] active:cursor-grabbing max-[640px]:[mask-image:linear-gradient(90deg,transparent,#000_6%,#000_94%,transparent)]" role="region" aria-roledescription="carousel" aria-label="Clinic services" onPointerEnter={(event) => {
            if (event.pointerType === 'mouse') motion.current.hovered = true;
        }} onPointerLeave={() => {
            motion.current.hovered = false;
        }} onPointerDown={onPointerDown} onPointerMove={onPointerMove} onPointerUp={endDrag} onPointerCancel={endDrag} onDragStart={(event) => event.preventDefault()}>
        <div ref={viewport}>
          <ul ref={strip} className="flex list-none will-change-transform" style={{ gap: GAP }}>
            {loop.map((service, i) => (<li key={i} className="flex shrink-0" style={{ width: cardWidth || undefined }} aria-hidden={i >= count ? 'true' : undefined}>
                {/* Icon tiles alternate lavender / gold, like the features card. */}
                <div className={`flex w-full flex-col gap-3 rounded-[22px] border border-[rgb(25_4_63/0.06)] p-7 outline-3 outline-offset-4 [transition:box-shadow_250ms_ease-out,border-color_250ms_ease-out,background-color_250ms_ease-out,outline-color_300ms_ease-out] ${i % count === highlighted ? 'bg-[#faf7ff] outline-[#ffbb50]' : 'bg-white outline-transparent'} text-left shadow-[0_1px_2px_rgb(25_4_63/0.05),0_18px_40px_-20px_rgb(25_4_63/0.25)] hover:border-[rgb(25_4_63/0.2)] hover:bg-[#faf7ff] hover:shadow-[0_1px_2px_rgb(25_4_63/0.05),0_18px_40px_-20px_rgb(25_4_63/0.25),0_0_0_2px_rgb(25_4_63/0.08),0_0_36px_2px_rgb(25_4_63/0.15)] max-[640px]:p-6`}>
                  <div className={`flex size-14 shrink-0 items-center justify-center rounded-2xl ${i % count % 2 ? 'bg-[#FEF3C7]' : 'bg-[#EDE9F8]'}`}>
                    <img loading="lazy" src={icon} alt="" draggable={false} className="size-8 object-contain"/>
                  </div>
                  <h3 className="text-[22px] leading-[1.3] font-bold text-[#111827]">{service.name}</h3>
                  <p className="text-[16px] leading-normal text-[#333]">{service.description}</p>
                </div>
              </li>))}
          </ul>
        </div>
      </div>);
}
