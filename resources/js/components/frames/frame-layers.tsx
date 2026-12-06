import { useEffect, useLayoutEffect, useRef, useState } from "react"
import { createPortal } from "react-dom"
import { usePage } from "@inertiajs/react"
import { ArrowDownToLineIcon, XIcon } from "lucide-react"

import { CHECKER, FramePreview } from "@/components/frames/frame-preview"
import {
    LAYER_LABELS,
    LAYERS,
    VARIANT_LABELS,
    VARIANTS,
    dropAssignments,
    rolesOf,
    type FrameSlot,
} from "@/components/frames/frame-rules"
import type { FrameData, FrameLayer, FrameVariant, SamplePhotos, SlotAssignment } from "@/components/frames/types"
import { cn } from "@/lib/utils"

type FrameLayersProps = {
    frame: FrameData
    /** Gets the slot changes of a drop, to be saved. */
    onChange: (change: { assignments: SlotAssignment[] }) => void
}

/** A page picked up, by the pointer or by a click, and the cell it comes from if it was already placed. */
type Lift = { pageId: number; from: FrameSlot | null }

type Ghost = { pageId: number; x: number; y: number; tilt: number }

/** `background:x1`, or `background:both` for both variants. */
type DropKey = `${FrameLayer}:${FrameVariant | "both"}`

const GHOST_WIDTH = 84
const PHOTOS: Record<FrameVariant, string> = { x1: "1 photo", x4: "4 photos" }
const TARGETS: { variant: FrameVariant | "both"; label: string }[] = [
    { variant: "x1", label: "×1 only" },
    { variant: "both", label: "×1 + ×4" },
    { variant: "x4", label: "×4 only" },
]

const parse = (key: DropKey) => key.split(":") as [FrameLayer, FrameVariant | "both"]
const dropAt = ({ clientX, clientY }: PointerEvent) =>
    (document.elementFromPoint(clientX, clientY)?.closest<HTMLElement>("[data-drop]")?.dataset.drop as DropKey | undefined) ?? null
const reducedMotion = () => window.matchMedia("(prefers-reduced-motion: reduce)").matches
const variantsLabel = (variants: FrameVariant[]) => variants.map((variant) => VARIANT_LABELS[variant]).join(" + ")

/**
 * The pages of the design in a strip, dragged (or clicked, then placed) onto the frame's layers: one drop zone for
 * the background at first, then a row per layer whose cell spans ×1 and ×4 while one page serves both, with the
 * result of each variant underneath.
 */
export function FrameLayers({ frame, onChange }: FrameLayersProps) {
    const { samplePhotos } = usePage<{ samplePhotos: SamplePhotos }>().props
    const [lift, setLift] = useState<Lift | null>(null)
    const [over, setOver] = useState<DropKey | null>(null)
    const [ghost, setGhost] = useState<Ghost | null>(null)
    const [landing, setLanding] = useState<DropKey | "nowhere" | null>(null)
    const ghostRef = useRef<HTMLDivElement>(null)
    const dragged = useRef(false)

    const pageOf = (pageId: number | null) => frame.pages.find((page) => page.id === pageId)
    const started = LAYERS.some((layer) => VARIANTS.some((variant) => frame.slots[layer][variant] !== null))

    function place(key: DropKey | null, { pageId, from }: Lift) {
        const [layer, variant] = key ? parse(key) : []
        const assignments = dropAssignments(pageId, layer && variant ? { layer, variant } : null, from)

        if (assignments.length > 0) {
            onChange({ assignments })
        }
        setLift(null)
    }

    function startDrag(event: React.PointerEvent, picked: Lift) {
        if (event.pointerType === "touch" || event.button !== 0) {
            return
        }
        event.preventDefault()

        const start = { x: event.clientX, y: event.clientY }
        let moving = false
        let tilt = 0
        let lastX = event.clientX

        const move = (pointer: PointerEvent) => {
            if (!moving) {
                if (Math.hypot(pointer.clientX - start.x, pointer.clientY - start.y) < 5) {
                    return
                }
                moving = true
                setLift(picked)
            }
            tilt = Math.max(-10, Math.min(10, tilt * 0.7 + (pointer.clientX - lastX) * 0.6))
            lastX = pointer.clientX
            setOver(dropAt(pointer))
            setGhost({ pageId: picked.pageId, x: pointer.clientX, y: pointer.clientY, tilt })
        }
        const up = (end: PointerEvent) => {
            window.removeEventListener("pointermove", move)
            window.removeEventListener("pointerup", up)
            window.removeEventListener("pointercancel", up)
            if (!moving) {
                return
            }
            dragged.current = true
            setTimeout(() => { dragged.current = false })
            setOver(null)
            // A cancelled gesture puts the page back where it was. The targets appear once the drag starts, so a quick
            // flick is resolved where the pointer is let go.
            const dropped = end.type === "pointercancel" ? null : dropAt(end)
            place(dropped, end.type === "pointercancel" ? { ...picked, from: null } : picked)
            setLanding(dropped ?? "nowhere")
        }

        window.addEventListener("pointermove", move)
        window.addEventListener("pointerup", up)
        window.addEventListener("pointercancel", up)
    }

    // The ghost flies into the cell it was dropped on, or fades where it was let go.
    useLayoutEffect(() => {
        if (!landing) {
            return
        }
        const done = () => { setGhost(null); setLanding(null) }
        const element = ghostRef.current
        const [layer, variant] = landing === "nowhere" ? [] : parse(landing)
        const cell = layer
            ? document.querySelector(`[data-cell="${layer}:${variant}"] [data-slot]`) ?? document.querySelector(`[data-cell^="${layer}:"] [data-slot]`)
            : null

        if (!element || reducedMotion()) {
            return done()
        }
        if (!cell) {
            element.animate([{ opacity: 1 }, { opacity: 0, transform: `${element.style.transform} scale(0.6)` }], { duration: 200 }).onfinish = done
            return
        }
        const to = cell.getBoundingClientRect()
        element.animate(
            [{ transform: element.style.transform }, { transform: `translate(${to.left}px, ${to.top}px) rotate(0deg) scale(${to.width / GHOST_WIDTH})` }],
            { duration: 260, easing: "cubic-bezier(.2,.8,.2,1)", fill: "forwards" },
        ).onfinish = done
    }, [landing])

    // Escape puts a picked page back, without closing the sheet.
    useEffect(() => {
        if (!lift) {
            return
        }
        const cancel = (event: KeyboardEvent) => {
            if (event.key === "Escape") {
                event.stopPropagation()
                setLift(null)
            }
        }
        window.addEventListener("keydown", cancel, true)

        return () => window.removeEventListener("keydown", cancel, true)
    }, [lift])

    const target = (key: DropKey) => ({
        "data-drop": key,
        role: "button",
        tabIndex: 0,
        onClick: (event: React.MouseEvent) => {
            event.stopPropagation()
            if (lift) {
                place(key, lift)
            }
        },
        onKeyDown: (event: React.KeyboardEvent) => {
            if (lift && (event.key === "Enter" || event.key === " ")) {
                event.preventDefault()
                place(key, lift)
            }
        },
        className: cn(
            "rounded-lg border-[1.5px] border-dashed outline-none transition-[background-color,border-color,transform] duration-150 focus-visible:ring-2 focus-visible:ring-ring",
            lift && "border-foreground/40",
            over === key && "scale-[1.02] border-solid border-foreground bg-muted",
        ),
    })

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
                        <div
                            key={page.id}
                            data-slot={key}
                            onPointerDown={(event) => startDrag(event, { pageId: page.id, from })}
                            onClick={() => !dragged.current && setLift({ pageId: page.id, from })}
                            className={cn(
                                "w-16 shrink-0 cursor-grab touch-none animate-in duration-300 fade-in zoom-in-90",
                                lift?.from?.layer === layer && lift.from.variants.join() === variants.join() && "opacity-35",
                            )}
                        >
                            <FramePreview frame={frame} page={page} size="sm" transparent={layer === "overlay"} className="w-16" />
                        </div>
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
                            {TARGETS.map(({ variant, label }) => {
                                const key = `${layer}:${variant}` as const

                                return (
                                    <div
                                        key={key}
                                        {...target(key)}
                                        aria-label={`${LAYER_LABELS[layer]} ${label}`}
                                        className={cn(target(key).className, "grid place-items-center bg-card text-xs font-medium")}
                                    >
                                        {label}
                                    </div>
                                )
                            })}
                        </div>
                    )}
                </div>
            </div>
        )
    }

    const result = (variant: FrameVariant) => {
        const samplePhoto = samplePhotos[frame.orientation][variant]
        const background = pageOf(frame.slots.background[variant])
        const overlay = pageOf(frame.slots.overlay[variant])

        return (
            <div key={variant} data-result={variant} className="flex justify-center py-1">
                {background ? (
                    <div className="relative w-[124px] shadow-md">
                        <FramePreview frame={frame} page={background} size="md" />
                        <img src={samplePhoto} alt="" className="absolute inset-0 size-full object-cover" />
                        {/* The transparent version, else the normal export while it downloads. */}
                        {(overlay?.transparent_image_url ?? overlay?.image_url) && (
                            <img src={overlay.transparent_image_url ?? overlay.image_url ?? undefined} alt="" className="absolute inset-0 size-full object-cover" />
                        )}
                    </div>
                ) : (
                    <div
                        className="flex w-[124px] items-center justify-center rounded-sm border-[1.5px] border-dashed p-2 text-center text-xs text-destructive"
                        style={{ aspectRatio: `${frame.width} / ${frame.height}` }}
                    >
                        No {VARIANT_LABELS[variant]} background: clients won't see this variant
                    </div>
                )}
            </div>
        )
    }

    return (
        <div className="flex flex-col gap-5">
            <section className="flex flex-col gap-2">
                <div className="flex items-baseline justify-between gap-3">
                    <span className="text-xs font-medium tracking-wide text-muted-foreground uppercase">Pages of the Canva design</span>
                    <span className="text-xs text-muted-foreground">{lift ? "Now pick a spot below · Esc to cancel" : "Drag a page, or click it"}</span>
                </div>
                <div className="flex gap-2.5 overflow-x-auto px-1 pt-2.5 pb-2.5">
                    {frame.pages.map((page) => {
                        const roles = rolesOf(frame, page.id)
                        const lifted = lift?.pageId === page.id && !lift.from

                        return (
                            <button
                                key={page.id}
                                type="button"
                                data-page-tile={page.position}
                                aria-pressed={lifted}
                                aria-label={`Page ${page.position + 1}${roles ? `, ${LAYER_LABELS[roles.layer]} ${variantsLabel(roles.variants)}` : ""}`}
                                onPointerDown={(event) => startDrag(event, { pageId: page.id, from: null })}
                                onClick={() => !dragged.current && setLift(lifted ? null : { pageId: page.id, from: null })}
                                className="group flex w-[84px] shrink-0 cursor-grab flex-col gap-1.5 text-left outline-none"
                            >
                                <FramePreview
                                    frame={frame}
                                    page={page}
                                    size="sm"
                                    className={cn(
                                        "w-[84px] transition-[transform,box-shadow,opacity] duration-200 group-hover:-translate-y-0.5 group-hover:shadow-md group-focus-visible:ring-2 group-focus-visible:ring-ring",
                                        roles && "ring-2 ring-foreground",
                                        lifted && "-translate-y-1.5 -rotate-2 shadow-lg ring-2 ring-foreground",
                                        lift?.pageId === page.id && !lift.from && ghost && "opacity-35",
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
                            </button>
                        )
                    })}
                </div>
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
                    <div
                        {...target("background:both")}
                        aria-label="Background for ×1 and ×4"
                        className={cn(target("background:both").className, "grid min-h-[200px] place-items-center p-6 text-center", lift && "bg-muted/40")}
                    >
                        <div className="flex flex-col items-center gap-1.5">
                            <ArrowDownToLineIcon className="mb-1 size-7 text-muted-foreground" />
                            <span className="font-medium">{lift ? `Drop page ${(pageOf(lift.pageId)?.position ?? 0) + 1} here` : "Drag the background page here"}</span>
                            <span className="max-w-[34ch] text-xs text-muted-foreground">
                                It becomes the background of ×1 and ×4. You can then give ×4 its own background and add overlays.
                            </span>
                        </div>
                    </div>
                )}
            </section>

            {ghost && createPortal(
                <div
                    ref={ghostRef}
                    className="pointer-events-none fixed top-0 left-0 z-[100] origin-top-left overflow-hidden rounded-sm shadow-2xl ring-2 ring-foreground"
                    style={{ width: GHOST_WIDTH, transform: `translate(${ghost.x - GHOST_WIDTH / 2}px, ${ghost.y - 60}px) rotate(${reducedMotion() ? 0 : ghost.tilt}deg) scale(1.04)` }}
                >
                    <FramePreview frame={frame} page={pageOf(ghost.pageId)} size="md" className="rounded-none border-0" />
                </div>,
                document.body,
            )}
        </div>
    )
}
