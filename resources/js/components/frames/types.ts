export type FrameStatus = "pending" | "published" | "ignored"
export type FrameOrientation = "portrait" | "landscape"
export type FrameCategory = "wedding" | "birthday" | "baptism" | "corporate" | "party" | "holidays"
export type FrameVariant = "x1" | "x4"

export type FramePageData = {
    id: number
    position: number
    variant: FrameVariant | null
    /** The page exported from Canva; null until the sync brings it. */
    image_url: string | null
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
    can_be_published: boolean
    missing_variants: FrameVariant[]
    pages: FramePageData[]
}

/** Where the app stands with Canva, as the frames page receives it. */
export type CanvaState = {
    /** A Canva client id is configured. */
    enabled: boolean
    connected: boolean
    syncing: boolean
    last_synced_at: string | null
}
