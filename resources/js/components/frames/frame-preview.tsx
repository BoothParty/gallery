import { usePage } from "@inertiajs/react"

import { backgroundPage } from "@/components/frames/frame-rules"
import type { FrameData, FramePageData, FrameVariant, SamplePhotos } from "@/components/frames/types"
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
    className?: string
    /** Laid over the page. */
    children?: React.ReactNode
}

/**
 * The thumbnail of a page, or of its version without background with `transparent`. The server sends that version
 * only for an overlay, so a page just dropped there shows its normal thumbnail until the server answers, as it does
 * while that version downloads.
 */
export function pageImageUrl(page: FramePageData | undefined, { transparent = false } = {}): string | null {
    return (transparent ? page?.transparent_thumbnail_url : null) ?? page?.thumbnail_url ?? null
}

/**
 * A page of a frame: its Canva export when there is one, otherwise a blank
 * sheet at the frame's ratio with its name, for pages the sync has not exported.
 */
export function FramePreview({ frame, page, size, dimmed = false, transparent = false, className, children }: FramePreviewProps) {
    const imageUrl = pageImageUrl(page, { transparent })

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
            {children}
        </div>
    )
}

type FrameResultProps = Pick<FramePreviewProps, "frame" | "dimmed" | "className"> & { variant: FrameVariant }

/** A variant as clients see it: its background, the sample photos, then its overlay. */
export function FrameResult({ frame, variant, dimmed, className }: FrameResultProps) {
    const { samplePhotos } = usePage<{ samplePhotos: SamplePhotos }>().props
    const overlay = frame.pages.find((page) => page.id === frame.slots.overlay[variant])
    // The transparent version, else the normal one until the server sends it.
    const overlayUrl = pageImageUrl(overlay, { transparent: true })

    return (
        <FramePreview frame={frame} page={backgroundPage(frame, variant)} size="md" dimmed={dimmed} className={className}>
            <img src={samplePhotos[frame.orientation][variant]} alt="" loading="lazy" decoding="async" className="absolute inset-0 size-full object-cover" />
            {overlayUrl && <img src={overlayUrl} alt="" loading="lazy" decoding="async" className="absolute inset-0 size-full object-cover" />}
        </FramePreview>
    )
}
