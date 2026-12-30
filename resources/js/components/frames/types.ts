export type FrameStatus = "pending" | "published" | "ignored"
export type FrameOrientation = "portrait" | "landscape"
export type FrameVariant = "x1" | "x4"
/** Under the photos (background) or over them (overlay). */
export type FrameLayer = "background" | "overlay"

/** The page id in each layer for each variant, as `FrameResource` sends it. */
export type FrameSlots = Record<FrameLayer, Record<FrameVariant, number | null>>

export type FramePageData = {
    id: number
    position: number
    /** A small WebP of the page exported from Canva; null until the sync brings the page. */
    thumbnail_url: string | null
    /** The same without background, laid over a background; sent only for an overlay. */
    transparent_thumbnail_url: string | null
}

/** One frame as `FrameResource` sends it. */
export type FrameData = {
    id: string
    name: string
    status: FrameStatus
    hidden: boolean
    orientation: FrameOrientation
    width: number
    height: number
    /** Ids of the categories, colours and themes in `FrameOptions`, each in the order the page lists them. */
    categories: number[]
    colors: number[]
    themes: number[]
    canva: {
        title: string
        edit_url: string
    }
    slots: FrameSlots
    /** The pages in a slot, with the first one when there is no background; the sheet loads the others. */
    pages: FramePageData[]
    /** Every page of the design, listed in `pages` or not. */
    pages_count: number
    /** Some pages are still to be exported from Canva or downloaded. */
    awaiting_pages: boolean
}

/** One slot change as the server takes it: a page put in a layer for a variant, or that slot emptied with null. */
export type SlotAssignment = { layer: FrameLayer; variant: FrameVariant; page_id: number | null }

/** The lists of values frames carry, several of each per frame. */
export type FrameOptionKind = "category" | "color" | "theme"

/**
 * What the screen saves on one frame: the fields `UpdateFrameRequest` takes. Categories, colours and themes go one at
 * a time (`add_color`, `remove_theme`…) and slots one change after another, so two quick changes never undo each other.
 */
export type FrameChange = Partial<Pick<FrameData, "name" | "orientation" | "hidden">>
    & Partial<Record<`${"add" | "remove"}_${FrameOptionKind}`, number>>
    & { assignments?: SlotAssignment[] }

/** A value frames can carry (a category, a colour or a theme), as the frames page receives it. */
export type FrameOption = { id: number; label: string }

/** A colour a frame can have: an option with the hex shown in its swatch. */
export type ColorOption = FrameOption & { hex: string }

/** Every list of values frames can carry, each in the order shown everywhere. */
export type CategoryOption = FrameOption & { help: string | null }

/** A theme, with the frame illustrating it in the clients' questionnaire. */
export type ThemeOption = FrameOption & { sample_frame: string | null }

export type FrameOptions = { categories: CategoryOption[]; colors: ColorOption[]; themes: ThemeOption[] }

/** Stand-ins for the guests' photos, by orientation and variant: transparent images the size of the frame. */
export type SamplePhotos = Record<FrameOrientation, Record<FrameVariant, string>>

/** Where the app stands with Canva, as the frames page receives it. */
export type CanvaState = {
    /** A Canva client id is configured. */
    enabled: boolean
    connected: boolean
    syncing: boolean
    last_synced_at: string | null
}
