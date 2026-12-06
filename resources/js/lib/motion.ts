/**
 * Whether the visitor asked their system for less motion: animations are
 * then skipped rather than slowed down.
 */
export function prefersReducedMotion(): boolean {
    return window.matchMedia('(prefers-reduced-motion: reduce)').matches;
}
