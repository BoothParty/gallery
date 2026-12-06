export type FrameStatus = "pending" | "published" | "ignored"
export type FrameOrientation = "portrait" | "landscape"
export type FrameCategory = "wedding" | "birthday" | "baptism" | "corporate" | "party" | "holidays"
export type FrameVariant = "x1" | "x4"
/** Under the photos (background) or over them (overlay). */
export type FrameLayer = "background" | "overlay"

/** The page id in each layer for each variant, as `FrameResource` sends it. */
export type FrameSlots = Record<FrameLayer, Record<FrameVariant, number | null>>

export type FramePageData = {
    id: number
    position: number
    /** The page exported from Canva; null until the sync brings it. */
    image_url: string | null
    /** The same page without background, laid over a background when the page is an overlay. */
    transparent_image_url: string | null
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
    categories: FrameCategory[]
    published_at: string | null
    created_at: string | null
    canva: {
        design_id: string
        title: string
        edit_url: string
        updated_at: string | null
    }
    slots: FrameSlots
    can_be_published: boolean
    missing_variants: FrameVariant[]
    pages: FramePageData[]
}

/** One slot change as the server takes it: a page put in a layer for a variant, or that slot emptied with null. */
export type SlotAssignment = { layer: FrameLayer; variant: FrameVariant; page_id: number | null }

/**
 * What the screen saves on one frame: the fields `UpdateFrameRequest` takes.
 * Categories go one at a time and slots one change after another, so two quick changes never undo each other.
 */
export type FrameChange = Partial<Pick<FrameData, "name" | "orientation" | "hidden">>
    & { add_category?: FrameCategory; remove_category?: FrameCategory; assignments?: SlotAssignment[] }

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
