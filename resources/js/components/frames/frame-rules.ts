import type { FrameChange, FrameData, FrameLayer, FrameOptions, FramePageData, FrameVariant, SlotAssignment } from "@/components/frames/types"

export const VARIANTS: FrameVariant[] = ["x1", "x4"]

export const VARIANT_LABELS: Record<FrameVariant, string> = { x1: "×1", x4: "×4" }

export const LAYERS: FrameLayer[] = ["background", "overlay"]

export const LAYER_LABELS: Record<FrameLayer, string> = { background: "Background", overlay: "Overlay" }

export const ORIENTATION_LABELS = { portrait: "Portrait", landscape: "Landscape" } as const

/** The variants without a background yet, one-photo first: same rule as `Frame::missingVariants()`. */
export function missingVariants(frame: FrameData): FrameVariant[] {
    return VARIANTS.filter((variant) => frame.slots.background[variant] === null)
}

/** A category, a colour and a theme to be found and a background to be seen: same rule as `Frame::canBePublished()`. */
export function canBePublished(frame: FrameData): boolean {
    return frame.categories.length > 0 && frame.color !== null && frame.theme !== null && missingVariants(frame).length < VARIANTS.length
}

/** The first thing to fix on a design waiting for review, or null when nothing stands out. */
export function warningFor(frame: FrameData): string | null {
    const missing = missingVariants(frame)

    if (frame.categories.length === 0) {
        return "No category: pick one before publishing."
    }
    if (frame.color === null) {
        return "No colour: pick one before publishing."
    }
    if (frame.theme === null) {
        return "No theme: pick one before publishing."
    }
    if (missing.length === VARIANTS.length) {
        return "No background page."
    }
    if (missing.includes("x4")) {
        return "No ×4 background page."
    }
    if (missing.includes("x1")) {
        return "No ×1 background page."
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

    return {
        ...frame,
        slots: { ...frame.slots, [layer]: { ...frame.slots[layer], [variant]: pageId }, [other]: freed } as FrameData["slots"],
    }
}

/** Where a dragged page comes from: a layer, for one variant or both. */
export type FrameSlot = { layer: FrameLayer; variants: FrameVariant[] }

/**
 * The slot changes a drop makes: a page dragged out of a cell leaves it first, then fills the target for one variant
 * or both. Without a target, the page only leaves its cell.
 */
export function dropAssignments(
    pageId: number,
    target: { layer: FrameLayer; variant: FrameVariant | "both" } | null,
    from: FrameSlot | null,
): SlotAssignment[] {
    const leaving = (from?.variants ?? []).map((variant) => ({ layer: from!.layer, variant, page_id: null }))
    const placing = target === null ? [] : (target.variant === "both" ? VARIANTS : [target.variant])
        .map((variant) => ({ layer: target.layer, variant, page_id: pageId }))

    return [...leaving, ...placing]
}

/** Apply slot changes in order, as the server does. */
export function applyAssignments(frame: FrameData, assignments: SlotAssignment[]): FrameData {
    return assignments.reduce((current, { layer, variant, page_id }) => assignPage(current, layer, variant, page_id), frame)
}

/** A change as the server applies it (`Frame::applyChange()`), to show it before the server answers. */
export function applyChange(frame: FrameData, change: FrameChange): FrameData {
    const { add_category: added, remove_category: removed, assignments = [], ...fields } = change

    return {
        ...applyAssignments(frame, assignments),
        ...fields,
        categories: added !== undefined && !frame.categories.includes(added)
            ? [...frame.categories, added]
            : frame.categories.filter((category) => category !== removed),
    }
}

/** The layer a page is used in and for which variants, or null when no slot uses it. */
export function rolesOf(frame: FrameData, pageId: number): FrameSlot | null {
    for (const layer of LAYERS) {
        const variants = VARIANTS.filter((variant) => frame.slots[layer][variant] === pageId)

        if (variants.length > 0) {
            return { layer, variants }
        }
    }

    return null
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

/** Case- and accent-insensitive search on the name, the Canva title and the category, colour and theme labels. */
export function matchesSearch(frame: FrameData, query: string, options: FrameOptions): boolean {
    const needle = fold(query.trim())

    if (needle === "") {
        return true
    }

    const haystack = [
        frame.name,
        frame.canva.title,
        ...options.categories.filter((option) => frame.categories.includes(option.id)).map((option) => option.label),
        options.colors.find((option) => option.id === frame.color)?.label,
        options.themes.find((option) => option.id === frame.theme)?.label,
    ].join(" ")

    return fold(haystack).includes(needle)
}

/** "1 frame" / "3 frames". */
export function plural(count: number, word: string): string {
    return `${count} ${word}${count > 1 ? "s" : ""}`
}

/**
 * How many published frames go back to review when these options are removed: same rule as the server. A published
 * frame carrying a removed value goes back when, without it, it could no longer be published, even for something
 * else it already lacked.
 */
export function framesBackToReview(frames: FrameData[], kind: "category" | "color" | "theme", removedIds: number[]): number {
    const removed = new Set(removedIds)

    return frames.filter((frame) => {
        if (frame.status !== "published") {
            return false
        }
        if (kind === "category") {
            return frame.categories.some((id) => removed.has(id))
                && !canBePublished({ ...frame, categories: frame.categories.filter((id) => !removed.has(id)) })
        }

        const value = frame[kind]

        return value !== null && removed.has(value) && !canBePublished({ ...frame, [kind]: null })
    }).length
}
