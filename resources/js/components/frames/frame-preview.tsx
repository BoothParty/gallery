import type { FrameData, FramePageData } from "@/components/frames/types"
import { cn } from "@/lib/utils"

const SIZES = { xs: "w-14", sm: "w-20", md: "w-full", lg: "w-full max-w-[300px]" } as const

type FramePreviewProps = {
    frame: FrameData
    /** Undefined for a frame that has no page yet. */
    page: FramePageData | undefined
    size: keyof typeof SIZES
    /** Washed out, for a frame hidden from clients. */
    dimmed?: boolean
    className?: string
}

/**
 * A page of a frame: its Canva export when there is one, otherwise a blank
 * sheet at the frame's ratio with its name, for pages the sync has not exported.
 */
export function FramePreview({ frame, page, size, dimmed = false, className }: FramePreviewProps) {
    return (
        <div
            className={cn(
                "relative flex items-center justify-center overflow-hidden rounded-sm border bg-muted/60 shadow-xs",
                SIZES[size],
                dimmed && "opacity-45 grayscale",
                className,
            )}
            style={{ aspectRatio: `${frame.width} / ${frame.height}` }}
        >
            {page?.image_url ? (
                <img src={page.image_url} alt="" className="size-full object-cover" />
            ) : (
                size !== "xs" && size !== "sm" && (
                    <span className="truncate px-3 font-serif text-sm text-foreground/60">{frame.name}</span>
                )
            )}
        </div>
    )
}
