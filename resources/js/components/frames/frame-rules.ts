import type { FrameChange, FrameData, FrameLayer, FrameOptionKind, FrameOptions, FramePageData, FrameVariant, SlotAssignment } from "@/components/frames/types"

export const VARIANTS: FrameVariant[] = ["x1", "x4"]

export const VARIANT_LABELS: Record<FrameVariant, string> = { x1: "×1", x4: "×4" }

export const LAYERS: FrameLayer[] = ["background", "overlay"]

export const LAYER_LABELS: Record<FrameLayer, string> = { background: "Background", overlay: "Overlay" }

export const ORIENTATION_LABELS = { portrait: "Portrait", landscape: "Landscape" } as const

export const OPTION_KINDS: FrameOptionKind[] = ["category", "color", "theme"]

/** The field of `FrameData` holding the values of each list. */
export const OPTION_LIST = { category: "categories", color: "colors", theme: "themes" } as const satisfies Record<FrameOptionKind, keyof FrameData>

/** The change adding a value of a list to a frame, or taking it away when the frame has it. */
export function toggleOption(frame: FrameData, kind: FrameOptionKind, id: number): FrameChange {
    return { [`${frame[OPTION_LIST[kind]].includes(id) ? "remove" : "add"}_${kind}`]: id }
}

/** The variants without a background yet, one-photo first: same rule as `Frame::missingVariants()`. */
export function missingVariants(frame: FrameData): FrameVariant[] {
    return VARIANTS.filter((variant) => frame.slots.background[variant] === null)
}

/** At least a category, a colour and a theme to be found and a background to be seen: same rule as `Frame::canBePublished()`. */
export function canBePublished(frame: FrameData): boolean {
    return OPTION_KINDS.every((kind) => frame[OPTION_LIST[kind]].length > 0) && missingVariants(frame).length < VARIANTS.length
}

/** The first thing to fix on a design waiting for review, or null when nothing stands out. */
export function warningFor(frame: FrameData): string | null {
    const missing = missingVariants(frame)

    if (frame.categories.length === 0) {
        return "No category: pick one before publishing."
    }
    if (frame.colors.length === 0) {
        return "No colour: pick one before publishing."
    }
    if (frame.themes.length === 0) {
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
    const { assignments = [], name, orientation, hidden } = change
    const next = {
        ...applyAssignments(frame, assignments),
        ...(name !== undefined && { name }),
        ...(orientation !== undefined && { orientation }),
        ...(hidden !== undefined && { hidden }),
    }

    for (const kind of OPTION_KINDS) {
        const added = change[`add_${kind}`]
        const removed = change[`remove_${kind}`]
        const values = next[OPTION_LIST[kind]]

        next[OPTION_LIST[kind]] = added !== undefined && !values.includes(added) ? [...values, added] : values.filter((id) => id !== removed)
    }

    return next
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
        ...options.colors.filter((option) => frame.colors.includes(option.id)).map((option) => option.label),
        ...options.themes.filter((option) => frame.themes.includes(option.id)).map((option) => option.label),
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
export function framesBackToReview(frames: FrameData[], kind: FrameOptionKind, removedIds: number[]): number {
    const removed = new Set(removedIds)
    const list = OPTION_LIST[kind]

    return frames.filter((frame) => frame.status === "published"
        && frame[list].some((id) => removed.has(id))
        && !canBePublished({ ...frame, [list]: frame[list].filter((id) => !removed.has(id)) }),
    ).length
}
