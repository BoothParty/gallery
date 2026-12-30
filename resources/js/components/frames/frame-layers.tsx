import { ArrowDownToLineIcon, XIcon } from "lucide-react"

import { CHECKER, FramePreview, FrameResult } from "@/components/frames/frame-preview"
import {
    LAYER_LABELS,
    LAYERS,
    VARIANT_LABELS,
    VARIANTS,
    backgroundPage,
    dropAssignments,
    rolesOf,
} from "@/components/frames/frame-rules"
import { DraggablePage, DropTarget, PageDragArea, usePageDrag, type DropKey, type Lift } from "@/components/frames/page-drag"
import type { FrameData, FrameLayer, FrameVariant, SlotAssignment } from "@/components/frames/types"
import { Skeleton } from "@/components/ui/skeleton"
import { cn } from "@/lib/utils"

type FrameLayersProps = {
    /** With every page of its design, once loaded. */
    frame: FrameData
    pagesStatus: "loading" | "failed" | "ready"
    /** Gets the slot changes of a drop, to be saved. */
    onChange: (change: { assignments: SlotAssignment[] }) => void
}

const PHOTOS: Record<FrameVariant, string> = { x1: "1 photo", x4: "4 photos" }
const TARGETS: { variant: FrameVariant | "both"; label: string }[] = [
    { variant: "x1", label: "×1 only" },
    { variant: "both", label: "×1 + ×4" },
    { variant: "x4", label: "×4 only" },
]

const parse = (key: DropKey) => key.split(":") as [FrameLayer, FrameVariant | "both"]
const variantsLabel = (variants: FrameVariant[]) => variants.map((variant) => VARIANT_LABELS[variant]).join(" + ")

/**
 * The pages of the design in a strip, dragged (or clicked, then placed) onto the frame's layers: one drop zone for
 * the background at first, then a row per layer whose cell spans ×1 and ×4 while one page serves both, with the
 * result of each variant underneath.
 */
export function FrameLayers({ frame, pagesStatus, onChange }: FrameLayersProps) {
    const pageOf = (pageId: number | null) => frame.pages.find((page) => page.id === pageId)
    const started = LAYERS.some((layer) => VARIANTS.some((variant) => frame.slots[layer][variant] !== null))

    function place(key: DropKey | null, { pageId, from }: Lift) {
        const [layer, variant] = key ? parse(key) : []
        const assignments = dropAssignments(pageId, layer && variant ? { layer, variant } : null, from)

        if (assignments.length > 0) {
            onChange({ assignments })
        }
    }

    const drag = usePageDrag(place)
    const { lift } = drag

    /** One cell of a layer: the page serving `variants`, or an empty spot. */
    const cell = (layer: FrameLayer, variants: FrameVariant[]) => {
        const key = `${layer}:${variants.length === 2 ? "both" : variants[0]}`
        const page = pageOf(frame.slots[layer][variants[0]])
        const from = { layer, variants }

        return (
            <div
                key={key}
                data-cell={key}
                style={layer === "overlay" && !page ? CHECKER : undefined}
                className={cn(
                    "relative flex min-h-[118px] items-center gap-3 rounded-lg border-[1.5px] border-dashed p-2",
                    variants.length === 2 && "col-span-2",
                    page && "border-solid bg-card",
                    // While a page is picked up, only the drop targets show over the row.
                    lift && "invisible",
                )}
            >
                {page ? (
                    <>
                        <DraggablePage
                            key={page.id}
                            id={`Page ${page.position + 1} from ${LAYER_LABELS[layer]} ${variantsLabel(variants)}`}
                            lift={{ pageId: page.id, from }}
                            data-slot={key}
                            aria-label={`Page ${page.position + 1}, ${LAYER_LABELS[layer]} ${variantsLabel(variants)}`}
                            className="w-16 shrink-0 animate-in rounded-sm outline-none duration-300 fade-in zoom-in-90 focus-visible:ring-2 focus-visible:ring-ring"
                        >
                            <FramePreview frame={frame} page={page} size="sm" transparent={layer === "overlay"} className="w-16" />
                        </DraggablePage>
                        <span className="flex flex-col text-sm">
                            <span className="font-medium">Page {page.position + 1}</span>
                            <span className="text-xs text-muted-foreground">{LAYER_LABELS[layer]} {variantsLabel(variants)}</span>
                        </span>
                        <button
                            type="button"
                            aria-label={`Remove page ${page.position + 1} from ${LAYER_LABELS[layer]} ${variantsLabel(variants)}`}
                            onClick={() => place(null, { pageId: page.id, from })}
                            className="absolute top-1.5 right-1.5 rounded-md p-1 text-muted-foreground hover:bg-muted hover:text-foreground"
                        >
                            <XIcon className="size-3.5" />
                        </button>
                    </>
                ) : (
                    <span className="w-full text-center text-xs text-muted-foreground">
                        {layer === "background" ? `Required for ${variantsLabel(variants)}` : `Optional · ${variantsLabel(variants)}`}
                    </span>
                )}
            </div>
        )
    }

    /** A layer's cells: one spanning both variants while they share a page, else one per variant. */
    const row = (layer: FrameLayer) => {
        const shared = frame.slots[layer].x1 === frame.slots[layer].x4

        return (
            <div key={layer} className="contents">
                <span className="flex flex-col justify-center px-2.5">
                    <span className="text-sm font-semibold">{LAYER_LABELS[layer]}</span>
                    <span className="text-[11px] text-muted-foreground">{layer === "background" ? "Required" : "Optional"}</span>
                </span>
                <div data-layer-row={layer} className="relative col-span-2 grid grid-cols-2 gap-2.5">
                    {shared ? cell(layer, VARIANTS) : VARIANTS.map((variant) => cell(layer, [variant]))}
                    {lift && (
                        <div
                            className={cn(
                                "absolute inset-0 grid animate-in gap-1.5 duration-150 fade-in",
                                // Over one wide cell, both variants take the middle; over two cells, each keeps its own and a bridge joins them.
                                shared ? "grid-cols-[1fr_2fr_1fr]" : "grid-cols-[1fr_96px_1fr]",
                            )}
                        >
                            {TARGETS.map(({ variant, label }) => (
                                <DropTarget
                                    key={variant}
                                    dropKey={`${layer}:${variant}`}
                                    aria-label={`${LAYER_LABELS[layer]} ${label}`}
                                    className="grid place-items-center bg-card text-xs font-medium"
                                >
                                    {label}
                                </DropTarget>
                            ))}
                        </div>
                    )}
                </div>
            </div>
        )
    }

    const result = (variant: FrameVariant) => (
        <div key={variant} data-result={variant} className="flex justify-center py-1">
            {backgroundPage(frame, variant) ? (
                <FrameResult frame={frame} variant={variant} className="w-[168px] shadow-md" />
            ) : (
                <div
                    className="flex w-[168px] items-center justify-center rounded-sm border-[1.5px] border-dashed p-2 text-center text-xs text-destructive"
                    style={{ aspectRatio: `${frame.width} / ${frame.height}` }}
                >
                    No {VARIANT_LABELS[variant]} background: clients won't see this variant
                </div>
            )}
        </div>
    )

    return (
        <PageDragArea drag={drag} ghost={(pageId) => <FramePreview frame={frame} page={pageOf(pageId)} size="md" className="rounded-none border-0" />}>
            <div className="flex flex-col gap-5">
                <section className="flex flex-col gap-2">
                    <div className="flex items-baseline justify-between gap-3">
                        <span className="text-xs font-medium tracking-wide text-muted-foreground uppercase">Pages of the Canva design</span>
                        <span className="text-xs text-muted-foreground">{lift ? "Now pick a spot below · Esc to cancel" : "Drag a page, or click it"}</span>
                    </div>
                    <div className="flex gap-2.5 overflow-x-auto px-1 pt-2.5 pb-2.5">
                        {/* Not the pages known already: they would move once the others come in between. */}
                        {pagesStatus === "loading" && Array.from({ length: Math.min(frame.pages_count, 4) }, (_, index) => (
                            <Skeleton key={index} className="w-[168px] shrink-0 rounded-sm" style={{ aspectRatio: `${frame.width} / ${frame.height}` }} />
                        ))}
                        {pagesStatus !== "loading" && frame.pages.map((page) => {
                            const roles = rolesOf(frame, page.id)
                            const lifted = lift?.pageId === page.id && !lift.from

                            return (
                                <DraggablePage
                                    key={page.id}
                                    id={`Page ${page.position + 1}`}
                                    lift={{ pageId: page.id, from: null }}
                                    data-page-tile={page.position}
                                    aria-pressed={lifted}
                                    aria-label={`Page ${page.position + 1}${roles ? `, ${LAYER_LABELS[roles.layer]} ${variantsLabel(roles.variants)}` : ""}`}
                                    className="group flex w-[168px] shrink-0 flex-col gap-1.5 text-left outline-none"
                                >
                                    <FramePreview
                                        frame={frame}
                                        page={page}
                                        size="sm"
                                        className={cn(
                                            "w-[168px] transition-[transform,box-shadow,opacity] duration-200 group-hover:-translate-y-0.5 group-hover:shadow-md group-focus-visible:ring-2 group-focus-visible:ring-ring group-data-dragging:opacity-35",
                                            roles && "ring-2 ring-foreground",
                                            lifted && "-translate-y-1.5 -rotate-2 shadow-lg ring-2 ring-foreground",
                                        )}
                                    />
                                    <span className="flex min-h-[18px] flex-wrap items-center gap-1 text-xs font-medium">
                                        P{page.position + 1}
                                        {roles && (
                                            <span
                                                className={cn(
                                                    "rounded px-1 text-[10px] font-semibold",
                                                    roles.layer === "background" ? "bg-foreground text-background" : "ring-1 ring-foreground ring-inset",
                                                )}
                                            >
                                                {roles.layer === "background" ? "BG" : "OV"} {roles.variants.map((variant) => VARIANT_LABELS[variant]).join(" ")}
                                            </span>
                                        )}
                                    </span>
                                </DraggablePage>
                            )
                        })}
                    </div>
                    {pagesStatus === "failed" && (
                        <p role="alert" className="text-xs text-destructive">The other pages could not load. Close the frame and open it again.</p>
                    )}
                </section>

                <section className="flex flex-col gap-2">
                    <span className="text-xs font-medium tracking-wide text-muted-foreground uppercase">Layers</span>
                    {started ? (
                        <div className="grid animate-in grid-cols-[88px_minmax(0,1fr)_minmax(0,1fr)] gap-2.5 duration-300 fade-in slide-in-from-bottom-2">
                            <span />
                            {VARIANTS.map((variant) => (
                                <span key={variant} className="text-center text-sm font-medium">
                                    {VARIANT_LABELS[variant]} <span className="font-normal text-muted-foreground">{PHOTOS[variant]}</span>
                                </span>
                            ))}
                            {LAYERS.map(row)}
                            <span className="flex items-center pl-2.5 text-sm font-semibold">Result</span>
                            {VARIANTS.map(result)}
                        </div>
                    ) : (
                        <DropTarget
                            dropKey="background:both"
                            aria-label="Background for ×1 and ×4"
                            className={cn("grid min-h-[200px] place-items-center p-6 text-center", lift && "bg-muted/40")}
                        >
                            <div className="flex flex-col items-center gap-1.5">
                                <ArrowDownToLineIcon className="mb-1 size-7 text-muted-foreground" />
                                <span className="font-medium">{lift ? `Drop page ${(pageOf(lift.pageId)?.position ?? 0) + 1} here` : "Drag the background page here"}</span>
                                <span className="max-w-[34ch] text-xs text-muted-foreground">
                                    It becomes the background of ×1 and ×4. You can then give ×4 its own background and add overlays.
                                </span>
                            </div>
                        </DropTarget>
                    )}
                </section>
            </div>
        </PageDragArea>
    )
}
