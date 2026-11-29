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
 * A page of a frame: its Canva export when there is one, otherwise a sketch at
 * the frame's ratio with its photo slots, for pages the sync has not exported.
 */
export function FramePreview({ frame, page, size, dimmed = false, className }: FramePreviewProps) {
    const slots = page?.photo_slots ?? 0
    const small = size === "xs" || size === "sm"

    return (
        <div
            className={cn(
                "relative overflow-hidden rounded-sm border bg-muted/60 shadow-xs",
                SIZES[size],
                dimmed && "opacity-45 grayscale",
                className,
            )}
            style={{ aspectRatio: `${frame.width} / ${frame.height}` }}
        >
            {page?.image_url ? (
                <img src={page.image_url} alt="" className="size-full object-cover" />
            ) : (
                <div className={cn("flex size-full flex-col", small ? "gap-1 p-1.5" : "gap-2 p-3")}>
                    {slots > 0 && (
                        <div className={cn("grid flex-1", slots >= 4 ? "grid-cols-2" : "grid-cols-1", small ? "gap-0.5" : "gap-1.5")}>
                            {Array.from({ length: Math.min(slots, 4) }, (_, index) => (
                                <span key={index} className="rounded-[2px] bg-foreground/10" />
                            ))}
                        </div>
                    )}
                    {!small && (
                        <span className={cn("truncate text-center font-serif text-foreground/70", slots > 0 ? "text-xs" : "m-auto text-sm")}>
                            {frame.name}
                        </span>
                    )}
                </div>
            )}
        </div>
    )
}
