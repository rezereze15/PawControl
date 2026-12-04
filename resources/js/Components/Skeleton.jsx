/**
 * Loading placeholder block with a soft shimmer (static for reduced-motion users).
 * Size and shape come from `className` (e.g. "h-4 w-32", "size-10 rounded-full").
 * Hidden from screen readers: pair it with an aria-busy container or sr-only status text.
 */
export default function Skeleton({ className = "" }) {
    return <span aria-hidden="true" className={`paw-skeleton block rounded-md ${className}`}/>;
}
