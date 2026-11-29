import { FramePreview } from "@/components/frames/frame-preview"
import { CATEGORY_LABELS, ORIENTATION_LABELS, VARIANT_LABELS, VARIANTS, coverPage, isNew } from "@/components/frames/frame-rules"
import type { FrameData } from "@/components/frames/types"
import { Badge } from "@/components/ui/badge"
import { cn } from "@/lib/utils"

type FrameCardProps = {
    frame: FrameData
    onOpen: () => void
    /** Rendered over the preview's top-left corner, e.g. a selection checkbox. */
    corner?: React.ReactNode
    selected?: boolean
}

export function FrameCard({ frame, onOpen, corner, selected = false }: FrameCardProps) {
    const flag = frame.hidden ? "Hidden from clients" : isNew(frame) ? "New" : null

    return (
        <div
            data-frame-card={frame.name}
            className={cn(
                "relative flex flex-col overflow-hidden rounded-lg border bg-card transition-shadow",
                selected && "ring-2 ring-foreground",
            )}
        >
            <button
                type="button"
                onClick={onOpen}
                aria-label={`Edit the frame ${frame.name}`}
                className="flex h-[212px] items-center justify-center bg-muted/40 hover:bg-muted/70 focus-visible:outline-2 focus-visible:outline-ring"
            >
                {/* Sized by its longest side, so portrait and landscape cards line up. */}
                <FramePreview
                    frame={frame}
                    page={coverPage(frame)}
                    size="md"
                    dimmed={frame.hidden}
                    className={frame.width > frame.height ? "w-[172px]" : "h-[172px] w-auto"}
                />

            </button>

            {corner && <div className="absolute top-2.5 left-2.5">{corner}</div>}
            {flag && (
                <Badge variant={frame.hidden ? "default" : "success"} className="absolute top-2.5 right-2.5">
                    {flag}
                </Badge>
            )}

            <div className="flex flex-col gap-2 border-t px-3.5 py-3">
                <div className="flex items-center gap-2">
                    <span className="min-w-0 flex-1 truncate font-medium" title={frame.name}>{frame.name}</span>
                    {VARIANTS.map((variant) => {
                        const carried = frame.pages.some((page) => page.variant === variant)

                        return (
                            <span
                                key={variant}
                                title={carried ? `Variant ${VARIANT_LABELS[variant]}` : `Variant ${VARIANT_LABELS[variant]} missing`}
                                className={cn(
                                    "rounded border px-1.5 text-[11px] tabular-nums",
                                    carried ? "border-foreground/25" : "border-dashed text-muted-foreground line-through",
                                )}
                            >
                                {VARIANT_LABELS[variant]}
                            </span>
                        )
                    })}
                </div>
                <div className="flex items-center gap-2">
                    <div className="flex min-w-0 flex-1 flex-wrap gap-1">
                        {frame.categories.length > 0
                            ? frame.categories.map((category) => <Badge key={category} variant="neutral">{CATEGORY_LABELS[category]}</Badge>)
                            : <Badge variant="warning">No category</Badge>}
                    </div>
                    <span className="text-xs text-muted-foreground">{ORIENTATION_LABELS[frame.orientation]}</span>
                </div>
            </div>
        </div>
    )
}
