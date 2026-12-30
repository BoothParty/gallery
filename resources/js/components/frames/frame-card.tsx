import { FrameColorSwatch } from "@/components/frames/frame-color-swatch"
import { FramePreview, FrameResult } from "@/components/frames/frame-preview"
import { ORIENTATION_LABELS, VARIANT_LABELS, VARIANTS, backgroundPage, coverPage } from "@/components/frames/frame-rules"
import { CategoryBadges } from "@/components/frames/frame-ui"
import type { FrameData } from "@/components/frames/types"
import { useFrameOptions } from "@/components/frames/use-frame-options"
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
    const { colors, themes } = useFrameOptions()
    const frameColors = colors.filter((option) => frame.colors.includes(option.id))
    const frameThemes = themes.filter((option) => frame.themes.includes(option.id))
    /** The variant clients see first: ×1, else ×4. */
    const shownVariant = VARIANTS.find((variant) => backgroundPage(frame, variant))
    const previewSize = frame.width > frame.height ? "w-[172px]" : "h-[172px] w-auto"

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
                {shownVariant ? (
                    <FrameResult frame={frame} variant={shownVariant} dimmed={frame.hidden} className={previewSize} />
                ) : (
                    <FramePreview frame={frame} page={coverPage(frame)} size="md" dimmed={frame.hidden} className={previewSize} />
                )}
            </button>

            {corner && <div className="absolute top-2.5 left-2.5">{corner}</div>}
            {frame.hidden && <Badge className="absolute top-2.5 right-2.5">Hidden from clients</Badge>}

            <div className="flex flex-col gap-2 border-t px-3.5 py-3">
                <div className="flex items-center gap-2">
                    <span className="min-w-0 flex-1 truncate font-medium" title={frame.name}>{frame.name}</span>
                    {VARIANTS.map((variant) => {
                        const carried = frame.slots.background[variant] !== null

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
                        <CategoryBadges categories={frame.categories} />
                    </div>
                    <span className="text-xs text-muted-foreground">{ORIENTATION_LABELS[frame.orientation]}</span>
                </div>
                {(frameColors.length > 0 || frameThemes.length > 0) && (
                    <div className="flex min-w-0 items-center gap-1.5 text-xs text-muted-foreground">
                        {frameColors.map((color) => (
                            <span key={color.id} className="inline-flex min-w-0 items-center gap-1" data-frame-color={color.id} data-option-label={color.label}>
                                {/* A single colour is named beside its swatch; several only show their swatches, named on hover. */}
                                <FrameColorSwatch decorative={frameColors.length === 1} hex={color.hex} label={color.label} className="size-3.5" />
                                {frameColors.length === 1 && <span className="truncate">{color.label}</span>}
                            </span>
                        ))}
                        {frameColors.length > 0 && frameThemes.length > 0 && <span aria-hidden>·</span>}
                        {frameThemes.length > 0 && <span className="truncate">{frameThemes.map((theme) => theme.label).join(", ")}</span>}
                    </div>
                )}
            </div>
        </div>
    )
}
