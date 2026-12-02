import type { FrameData, FramePageData } from "@/components/frames/types"
import { cn } from "@/lib/utils"

/** Shows through the transparent parts of a page. */
export const CHECKER = {
    backgroundImage: "linear-gradient(45deg,var(--muted) 25%,transparent 25%,transparent 75%,var(--muted) 75%),linear-gradient(45deg,var(--muted) 25%,transparent 25%,transparent 75%,var(--muted) 75%)",
    backgroundSize: "14px 14px",
    backgroundPosition: "0 0,7px 7px",
}

const SIZES = { xs: "w-14", sm: "w-20", md: "w-full" } as const

type FramePreviewProps = {
    frame: FrameData
    /** Undefined for a frame that has no page yet. */
    page: FramePageData | undefined
    size: keyof typeof SIZES
    /** Washed out, for a frame hidden from clients. */
    dimmed?: boolean
    /** The page without background, over a checkerboard; the normal export until that version is downloaded. */
    transparent?: boolean
    /** The full export rather than its thumbnail, for the result shown larger. */
    full?: boolean
    className?: string
}

/**
 * The URL of a page's image: its thumbnail, or its full export with `full`. The server sends the full export only for a
 * background and the version without background only for an overlay, so right after a page is moved, before the
 * server answers, each falls back on what the page already has: the thumbnail, then the normal export.
 */
export function pageImageUrl(page: FramePageData | undefined, { transparent = false, full = false } = {}): string | null {
    const opaque = (full ? page?.image_url : null) ?? page?.thumbnail_url ?? null
    const clear = (full ? page?.transparent_image_url : null) ?? page?.transparent_thumbnail_url ?? null

    return transparent ? clear ?? opaque : opaque
}

/**
 * A page of a frame: its Canva export when there is one, otherwise a blank
 * sheet at the frame's ratio with its name, for pages the sync has not exported.
 */
export function FramePreview({ frame, page, size, dimmed = false, transparent = false, full = false, className }: FramePreviewProps) {
    const imageUrl = pageImageUrl(page, { transparent, full })

    return (
        <div
            className={cn(
                "relative flex items-center justify-center overflow-hidden rounded-sm border bg-muted/60 shadow-xs",
                SIZES[size],
                dimmed && "opacity-45 grayscale",
                className,
            )}
            style={{ aspectRatio: `${frame.width} / ${frame.height}`, ...(transparent ? CHECKER : {}) }}
        >
            {imageUrl ? (
                <img src={imageUrl} alt="" loading="lazy" decoding="async" className="size-full object-cover" />
            ) : (
                size !== "xs" && size !== "sm" && (
                    <span className="truncate px-3 font-serif text-sm text-foreground/60">{frame.name}</span>
                )
            )}
        </div>
    )
}
