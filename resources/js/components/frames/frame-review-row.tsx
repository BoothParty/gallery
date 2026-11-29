import { CircleAlertIcon } from "lucide-react"

import { FramePreview } from "@/components/frames/frame-preview"
import { CATEGORY_LABELS, ORIENTATION_LABELS, VARIANT_LABELS, canBePublished, coverPage, plural, warningFor } from "@/components/frames/frame-rules"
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
    // Designs can run to dozens of pages: only the mapped ones (or the first) are shown, the sheet lists them all.
    const mapped = frame.pages.filter((page) => page.variant !== null)
    const shownPages = mapped.length > 0 ? mapped : frame.pages.slice(0, 1)
    const otherPages = frame.pages.length - shownPages.length

    return (
        <div data-review-row={frame.name} className="flex flex-wrap items-center gap-5 rounded-lg border bg-card p-4">
            <div className="flex items-center gap-3">
                {shownPages.map((page) => (
                    <div key={page.id} data-review-page className="flex flex-col items-center gap-1.5">
                        <FramePreview frame={frame} page={page} size="sm" />
                        <span className={cn("text-[11px] tabular-nums", page.variant ? "text-foreground" : "text-muted-foreground")}>
                            P{page.position + 1} → {page.variant ? VARIANT_LABELS[page.variant] : "ignored"}
                        </span>
                    </div>
                ))}
                {frame.pages.length === 0 && <FramePreview frame={frame} page={undefined} size="sm" />}
                {otherPages > 0 && (
                    <span className="text-xs whitespace-nowrap text-muted-foreground">+{plural(otherPages, "other page")}</span>
                )}
            </div>

            <div className="flex min-w-[220px] flex-1 flex-col gap-1.5">
                <span className="font-medium">{frame.canva.title}</span>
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
