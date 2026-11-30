import { CircleAlertIcon } from "lucide-react"

import { FramePreview } from "@/components/frames/frame-preview"
import { CATEGORY_LABELS, LAYERS, ORIENTATION_LABELS, VARIANT_LABELS, canBePublished, coverPage, plural, rolesOf, warningFor } from "@/components/frames/frame-rules"
import type { FrameData } from "@/components/frames/types"
import { Badge } from "@/components/ui/badge"
import { Button } from "@/components/ui/button"
import { cn } from "@/lib/utils"

type FrameReviewRowProps = {
    frame: FrameData
    onIgnore: () => void
    onReview: () => void
    onPublish: () => void
}

/** A design found in Canva, with what it would publish and what to check first. */
export function FrameReviewRow({ frame, onIgnore, onReview, onPublish }: FrameReviewRowProps) {
    const warning = warningFor(frame)
    const publishable = canBePublished(frame)
    // Designs can run to dozens of pages: only the used ones (backgrounds first) or the first are shown, the sheet lists them all.
    const used = LAYERS.flatMap((layer) => frame.pages.filter((page) => rolesOf(frame, page.id)?.layer === layer))
    const shownPages = used.length > 0 ? used.slice(0, 2) : frame.pages.slice(0, 1)
    const otherPages = frame.pages.length - shownPages.length
    const landscape = frame.width > frame.height

    return (
        <div data-review-row={frame.name} className="flex flex-wrap items-center gap-5 rounded-lg border bg-card p-4">
            {/* Fixed-size slots and a fixed-width strip: rows line up whatever the orientation or page count. */}
            <div className="flex w-[296px] shrink-0 items-start gap-3">
                {/* Always two slots, so the counter never moves. */}
                {[0, 1].map((index) => {
                    const page = shownPages[index]
                    const roles = page ? rolesOf(frame, page.id) : null

                    return (
                        <div key={page?.id ?? `empty-${index}`} data-review-page={page ? "" : undefined} className="flex w-24 flex-col items-center gap-1.5">
                            <div className="flex size-24 items-center justify-center">
                                {(page || (index === 0 && frame.pages.length === 0)) && (
                                    <FramePreview frame={frame} page={page} size="sm" className={landscape ? "w-24" : "h-24 w-auto"} />
                                )}
                            </div>
                            {/* Two lines whatever the label, so rows keep one height. */}
                            <span className={cn("h-8 text-center text-[11px] leading-4 tabular-nums", roles ? "text-foreground" : "text-muted-foreground")}>
                                {page && `P${page.position + 1} → ${roles ? `${roles.layer} ${roles.variants.map((variant) => VARIANT_LABELS[variant]).join(" ")}` : "unused"}`}
                            </span>
                        </div>
                    )
                })}
                {otherPages > 0 && (
                    <span data-review-more className="flex h-24 items-center text-xs whitespace-nowrap text-muted-foreground">+{plural(otherPages, "other page")}</span>
                )}
            </div>

            <div className="flex min-w-[220px] flex-1 flex-col gap-1.5">
                <span data-review-title className="font-medium">{frame.canva.title}</span>
                <span className="text-xs text-muted-foreground">
                    {plural(frame.pages.length, "page")} · {frame.width} × {frame.height} px
                </span>
                <div className="flex flex-wrap items-center gap-1.5">
                    {frame.categories.length > 0
                        ? frame.categories.map((category) => <Badge key={category} variant="neutral">{CATEGORY_LABELS[category]}</Badge>)
                        : <Badge variant="warning">No category</Badge>}
                    <span className="text-xs text-muted-foreground">{ORIENTATION_LABELS[frame.orientation]}</span>
                </div>
                {warning && (
                    <span className={cn("flex items-center gap-1.5 text-xs", publishable ? "text-muted-foreground" : "text-destructive")}>
                        <CircleAlertIcon className="size-3.5" />
                        {warning}
                    </span>
                )}
            </div>

            <div className="flex gap-2">
                <Button variant="ghost" onClick={onIgnore}>Ignore</Button>
                <Button variant="outline" onClick={onReview}>Review</Button>
                <Button
                    data-publish
                    disabled={!publishable}
                    title={publishable ? "Publish to library" : "Add a category and map at least one page"}
                    onClick={onPublish}
                >
                    Publish
                </Button>
            </div>
        </div>
    )
}

type FrameIgnoredRowProps = {
    frame: FrameData
    onRequeue: () => void
}

export function FrameIgnoredRow({ frame, onRequeue }: FrameIgnoredRowProps) {
    return (
        <div data-ignored-row={frame.name} className="flex items-center gap-4 rounded-lg border bg-card px-4 py-3">
            <FramePreview frame={frame} page={coverPage(frame)} size="xs" />
            <div className="flex min-w-0 flex-1 flex-col">
                <span className="truncate font-medium">{frame.name}</span>
                <span className="truncate text-xs text-muted-foreground">Canva · {frame.canva.title}</span>
            </div>
            <Button variant="outline" size="sm" onClick={onRequeue}>Back to review</Button>
        </div>
    )
}
