import type { FrameCategory, FrameData, FrameLayer, FramePageData, FrameVariant } from "@/components/frames/types"

export const CATEGORIES: FrameCategory[] = ["wedding", "birthday", "baptism", "corporate", "party", "holidays"]

export const CATEGORY_LABELS: Record<FrameCategory, string> = {
    wedding: "Wedding",
    birthday: "Birthday",
    baptism: "Baptism",
    corporate: "Corporate",
    party: "Party",
    holidays: "Holidays",
}

export const VARIANTS: FrameVariant[] = ["x1", "x4"]

export const VARIANT_LABELS: Record<FrameVariant, string> = { x1: "×1", x4: "×4" }

export const LAYERS: FrameLayer[] = ["background", "overlay"]

export const LAYER_LABELS: Record<FrameLayer, string> = { background: "Background", overlay: "Overlay" }

export const ORIENTATION_LABELS = { portrait: "Portrait", landscape: "Landscape" } as const

/** The variants without a background yet, one-photo first: same rule as `Frame::missingVariants()`. */
export function missingVariants(frame: FrameData): FrameVariant[] {
    return VARIANTS.filter((variant) => frame.slots.background[variant] === null)
}

/** A category to be found and a background to be seen: same rule as `Frame::canBePublished()`. */
export function canBePublished(frame: FrameData): boolean {
    return frame.categories.length > 0 && missingVariants(frame).length < VARIANTS.length
}

/** The first thing to fix on a design waiting for review, or null when nothing stands out. */
export function warningFor(frame: FrameData): string | null {
    const missing = missingVariants(frame)

    if (frame.categories.length === 0) {
        return "No category: pick one before publishing."
    }
    if (missing.length === VARIANTS.length) {
        return "No background page."
    }
    if (missing.includes("x4")) {
        return "No ×4 variant in this design."
    }
    if (missing.includes("x1")) {
        return "No ×1 variant in this design."
    }

    return null
}

/**
 * Put a page in a layer for a variant, or empty that slot with null: same rule as `Frame::assignPage()`.
 * A page is never both background and overlay, so it leaves the other layer's slots.
 */
export function assignPage(frame: FrameData, layer: FrameLayer, variant: FrameVariant, pageId: number | null): FrameData {
    const other: FrameLayer = layer === "background" ? "overlay" : "background"
    const freed = Object.fromEntries(
        VARIANTS.map((each) => [each, pageId !== null && frame.slots[other][each] === pageId ? null : frame.slots[other][each]]),
    ) as Record<FrameVariant, number | null>

    return withRules({
        ...frame,
        slots: { ...frame.slots, [layer]: { ...frame.slots[layer], [variant]: pageId }, [other]: freed } as FrameData["slots"],
    })
}

/** One slot of a frame: a layer for a variant. */
export type FrameSlot = { layer: FrameLayer; variant: FrameVariant }

/**
 * Put a page in a layer for one variant or both, as a drop does. A page dragged out of another slot leaves it;
 * the notice says when the page had to leave the other layer.
 */
export function placePage(
    frame: FrameData,
    pageId: number,
    layer: FrameLayer,
    target: FrameVariant | "both",
    from: FrameSlot | null,
): { frame: FrameData; notice: string | null } {
    const variants = target === "both" ? VARIANTS : [target]
    let next = frame

    if (from && !(from.layer === layer && variants.includes(from.variant))) {
        next = assignPage(next, from.layer, from.variant, null)
    }

    const before = rolesOf(next, pageId)
    next = variants.reduce((current, variant) => assignPage(current, layer, variant, pageId), next)
    const position = frame.pages.find((page) => page.id === pageId)?.position ?? 0

    return {
        frame: next,
        notice: before && before.layer !== layer ? `Page ${position + 1} left ${LAYER_LABELS[before.layer]}: a page is never both.` : null,
    }
}

/** The layer a page is used in and for which variants, or null when no slot uses it. */
export function rolesOf(frame: FrameData, pageId: number): { layer: FrameLayer; variants: FrameVariant[] } | null {
    for (const layer of LAYERS) {
        const variants = VARIANTS.filter((variant) => frame.slots[layer][variant] === pageId)

        if (variants.length > 0) {
            return { layer, variants }
        }
    }

    return null
}

/** Recompute what the server works out, after a local change. */
export function withRules(frame: FrameData): FrameData {
    return { ...frame, can_be_published: canBePublished(frame), missing_variants: missingVariants(frame) }
}

/** The background page of a variant, if it has one. */
export function backgroundPage(frame: FrameData, variant: FrameVariant): FramePageData | undefined {
    return frame.pages.find((page) => page.id === frame.slots.background[variant])
}

/** The page clients see first: the ×1 background, else the ×4 one, else the first page. */
export function coverPage(frame: FrameData): FramePageData | undefined {
    return backgroundPage(frame, "x1") ?? backgroundPage(frame, "x4") ?? frame.pages[0]
}

const fold = (text: string) => text.normalize("NFD").replace(/\p{Diacritic}/gu, "").toLowerCase()

/** Case- and accent-insensitive search on the name, the Canva title and the category labels. */
export function matchesSearch(frame: FrameData, query: string): boolean {
    const needle = fold(query.trim())

    if (needle === "") {
        return true
    }

    const haystack = [frame.name, frame.canva.title, ...frame.categories.map((category) => CATEGORY_LABELS[category])].join(" ")

    return fold(haystack).includes(needle)
}

/** "1 frame" / "3 frames". */
export function plural(count: number, word: string): string {
    return `${count} ${word}${count > 1 ? "s" : ""}`
}
