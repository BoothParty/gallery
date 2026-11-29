import type { FrameCategory, FrameData, FramePageData, FrameVariant } from "@/components/frames/types"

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

export const ORIENTATION_LABELS = { portrait: "Portrait", landscape: "Landscape" } as const

const DAY = 24 * 60 * 60 * 1000

/** The variants no page carries yet, one-photo first: same rule as `Frame::missingVariants()`. */
export function missingVariants(frame: FrameData): FrameVariant[] {
    return VARIANTS.filter((variant) => !frame.pages.some((page) => page.variant === variant))
}

/** A category to be found and a mapped page to be seen: same rule as `Frame::canBePublished()`. */
export function canBePublished(frame: FrameData): boolean {
    return frame.categories.length > 0 && frame.pages.some((page) => page.variant !== null)
}

/** The first thing to check on a design waiting for review, or null when nothing stands out. */
export function warningFor(frame: FrameData): string | null {
    const missing = missingVariants(frame)

    if (frame.categories.length === 0) {
        return "No category detected in the Canva title."
    }
    if (frame.pages.filter((page) => page.photo_slots === 1).length > 1) {
        return "Several 1-photo pages: check which one is the ×1 variant."
    }
    if (missing.length === VARIANTS.length) {
        return "No page mapped."
    }
    if (missing.includes("x4")) {
        return "No ×4 variant in this design."
    }
    if (missing.includes("x1")) {
        return "No ×1 variant in this design."
    }

    return null
}

/** Map a page to a variant, or leave it out with null; the page that carried the variant is freed. */
export function assignVariant(frame: FrameData, pageId: number, variant: FrameVariant | null): FrameData {
    return withRules({
        ...frame,
        pages: frame.pages.map((page) => {
            if (page.id === pageId) {
                return { ...page, variant }
            }

            return variant !== null && page.variant === variant ? { ...page, variant: null } : page
        }),
    })
}

/** Recompute what the server works out, after a local change. */
export function withRules(frame: FrameData): FrameData {
    return { ...frame, can_be_published: canBePublished(frame), missing_variants: missingVariants(frame) }
}

/** The page clients see first: ×1, else ×4, else the first page. */
export function coverPage(frame: FrameData): FramePageData | undefined {
    return frame.pages.find((page) => page.variant === "x1")
        ?? frame.pages.find((page) => page.variant === "x4")
        ?? frame.pages[0]
}

/** Published less than a week ago. */
export function isNew(frame: FrameData): boolean {
    return frame.status === "published"
        && frame.published_at !== null
        && Date.now() - new Date(frame.published_at).getTime() < 7 * DAY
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
