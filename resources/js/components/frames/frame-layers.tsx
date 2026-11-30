import { useEffect, useLayoutEffect, useRef, useState } from "react"
import { createPortal } from "react-dom"
import { ArrowDownToLineIcon, XIcon } from "lucide-react"

import { FramePreview } from "@/components/frames/frame-preview"
import {
    LAYER_LABELS,
    LAYERS,
    VARIANT_LABELS,
    VARIANTS,
    assignPage,
    placePage,
    rolesOf,
    type FrameSlot,
} from "@/components/frames/frame-rules"
import type { FrameData, FrameLayer, FrameVariant } from "@/components/frames/types"
import { cn } from "@/lib/utils"

type FrameLayersProps = {
    frame: FrameData
    onChange: (frame: FrameData) => void
}

/** A page picked up, by the pointer or by a click, and the slot it comes from if it was already placed. */
type Lift = { pageId: number; from: FrameSlot | null }

type Ghost = { pageId: number; x: number; y: number; tilt: number }

/** `background:x1`, or `background:both` for a whole row. */
type DropKey = `${FrameLayer}:${FrameVariant | "both"}`

const GHOST_WIDTH = 84
const PHOTOS: Record<FrameVariant, string> = { x1: "1 photo", x4: "4 photos" }
const CHECKER = {
    backgroundImage: "linear-gradient(45deg,var(--muted) 25%,transparent 25%,transparent 75%,var(--muted) 75%),linear-gradient(45deg,var(--muted) 25%,transparent 25%,transparent 75%,var(--muted) 75%)",
    backgroundSize: "14px 14px",
    backgroundPosition: "0 0,7px 7px",
}

const parse = (key: DropKey) => key.split(":") as [FrameLayer, FrameVariant | "both"]
const reducedMotion = () => window.matchMedia("(prefers-reduced-motion: reduce)").matches

/**
 * The pages of the design in a strip, dragged (or clicked, then placed) onto the frame's layers: one drop zone for
 * the background at first, then a grid of layer × variant with the result of each variant underneath.
 */
export function FrameLayers({ frame, onChange }: FrameLayersProps) {
    const [lift, setLift] = useState<Lift | null>(null)
    const [over, setOver] = useState<DropKey | null>(null)
    const [ghost, setGhost] = useState<Ghost | null>(null)
    const [landing, setLanding] = useState<DropKey | "nowhere" | null>(null)
    const [notice, setNotice] = useState<{ text: string; undo: FrameData } | null>(null)
    const ghostRef = useRef<HTMLDivElement>(null)
    const dragged = useRef(false)

    const pageOf = (pageId: number | null) => frame.pages.find((page) => page.id === pageId)
    const started = LAYERS.some((layer) => VARIANTS.some((variant) => frame.slots[layer][variant] !== null))

    function place(key: DropKey | null, { pageId, from }: Lift) {
        if (key) {
            const [layer, target] = parse(key)
            const placed = placePage(frame, pageId, layer, target, from)
            onChange(placed.frame)
            setNotice(placed.notice ? { text: placed.notice, undo: frame } : null)
        } else if (from) {
            onChange(assignPage(frame, from.layer, from.variant, null))
            setNotice({
                text: `Page ${(pageOf(pageId)?.position ?? 0) + 1} removed from ${LAYER_LABELS[from.layer]} ${VARIANT_LABELS[from.variant]}.`,
                undo: frame,
            })
        }
        setLift(null)
    }

    function startDrag(event: React.PointerEvent, lifted: Lift) {
        let picked = lifted
        if (event.pointerType === "touch" || event.button !== 0) {
            return
        }
        event.preventDefault()

        const start = { x: event.clientX, y: event.clientY }
        let moving = false
        let tilt = 0
        let lastX = event.clientX
        let target: DropKey | null = null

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
            const zone = document.elementFromPoint(pointer.clientX, pointer.clientY)?.closest<HTMLElement>("[data-drop]")
            target = (zone?.dataset.drop as DropKey | undefined) ?? null
            setOver(target)
            setGhost({ pageId: picked.pageId, x: pointer.clientX, y: pointer.clientY, tilt })
        }
        const up = (end: PointerEvent) => {
            window.removeEventListener("pointermove", move)
            window.removeEventListener("pointerup", up)
            window.removeEventListener("pointercancel", up)
            if (end.type === "pointercancel") {
                target = null
                picked = { ...picked, from: null }
            }
            if (!moving) {
                return
            }
            dragged.current = true
            setTimeout(() => { dragged.current = false })
            setOver(null)
            place(target, picked)
            setLanding(target ? (`${parse(target)[0]}:${parse(target)[1] === "both" ? "x1" : parse(target)[1]}` as DropKey) : "nowhere")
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
        const cell = landing === "nowhere" ? null : document.querySelector(`[data-drop="${landing}"] [data-slot]`)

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

    useEffect(() => {
        if (!notice) {
            return
        }
        const timer = setTimeout(() => setNotice(null), 6000)

        return () => clearTimeout(timer)
    }, [notice])

    const zone = (key: DropKey) => ({
        "data-drop": key,
        role: "button",
        tabIndex: 0,
        onClick: () => lift && place(key, lift),
        onKeyDown: (event: React.KeyboardEvent) => {
            if (lift && (event.key === "Enter" || event.key === " ")) {
                event.preventDefault()
                place(key, lift)
            }
        },
        className: cn(
            "relative rounded-lg border-[1.5px] border-dashed transition-[background-color,border-color,transform] duration-150 outline-none focus-visible:ring-2 focus-visible:ring-ring",
            lift && "border-foreground/40 bg-muted/40",
            over === key && "scale-[1.02] border-solid border-foreground bg-muted",
        ),
    })

    const cell = (layer: FrameLayer, variant: FrameVariant) => {
        const key = `${layer}:${variant}` as const
        const page = pageOf(frame.slots[layer][variant])
        const from = { layer, variant }

        return (
            <div
                key={key}
                {...zone(key)}
                aria-label={`${LAYER_LABELS[layer]} ${VARIANT_LABELS[variant]}${page ? `, page ${page.position + 1}` : ", empty"}`}
                style={layer === "overlay" && !page ? CHECKER : undefined}
                className={cn(zone(key).className, "flex min-h-[118px] items-center gap-3 p-2")}
            >
                {page ? (
                    <>
                        <div
                            key={page.id}
                            data-slot={key}
                            onPointerDown={(event) => startDrag(event, { pageId: page.id, from })}
                            onClick={(event) => {
                                if (!lift) {
                                    event.stopPropagation()
                                    setLift({ pageId: page.id, from })
                                }
                            }}
                            className={cn(
                                "w-16 shrink-0 cursor-grab touch-none animate-in duration-300 fade-in zoom-in-90",
                                lift?.from?.layer === layer && lift.from.variant === variant && "opacity-35",
                            )}
                        >
                            <FramePreview frame={frame} page={page} size="sm" className="w-16" />
                        </div>
                        <span className="flex flex-col text-sm">
                            <span className="font-medium">Page {page.position + 1}</span>
                            <span className="text-xs text-muted-foreground">{LAYER_LABELS[layer]} {VARIANT_LABELS[variant]}</span>
                        </span>
                        <button
                            type="button"
                            aria-label={`Remove page ${page.position + 1} from ${LAYER_LABELS[layer]} ${VARIANT_LABELS[variant]}`}
                            onClick={(event) => {
                                event.stopPropagation()
                                place(null, { pageId: page.id, from })
                            }}
                            className="absolute top-1.5 right-1.5 rounded-md p-1 text-muted-foreground hover:bg-muted hover:text-foreground"
                        >
                            <XIcon className="size-3.5" />
                        </button>
                    </>
                ) : (
                    <span className="w-full text-center text-xs text-muted-foreground">
                        {layer === "background" ? <>{LAYER_LABELS[layer]} {VARIANT_LABELS[variant]}<br />Required</> : "Optional"}
                    </span>
                )}
            </div>
        )
    }

    const result = (variant: FrameVariant) => {
        const background = pageOf(frame.slots.background[variant])
        const overlay = pageOf(frame.slots.overlay[variant])

        return (
            <div key={variant} data-result={variant} className="flex justify-center py-1">
                {background ? (
                    <div className="relative w-[124px] shadow-md">
                        <FramePreview frame={frame} page={background} size="md" />
                        {overlay?.image_url && <img src={overlay.image_url} alt="" className="absolute inset-0 size-full object-cover" />}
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
                                aria-label={`Page ${page.position + 1}${roles ? `, ${LAYER_LABELS[roles.layer]} ${roles.variants.map((variant) => VARIANT_LABELS[variant]).join(" ")}` : ""}`}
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
                                        lift?.pageId === page.id && ghost && "opacity-35",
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
                        {LAYERS.map((layer) => (
                            <div key={layer} className="contents">
                                <div {...zone(`${layer}:both`)} aria-label={`${LAYER_LABELS[layer]} for ×1 and ×4`} className={cn(zone(`${layer}:both`).className, "flex flex-col justify-center px-2.5", !lift && "border-transparent")}>
                                    <span className="text-sm font-semibold">{LAYER_LABELS[layer]}</span>
                                    <span className="text-[11px] text-muted-foreground">
                                        {lift ? "×1 + ×4" : layer === "background" ? "Required" : "Optional"}
                                    </span>
                                </div>
                                {VARIANTS.map((variant) => cell(layer, variant))}
                            </div>
                        ))}
                        <span className="flex items-center pl-2.5 text-sm font-semibold">Result</span>
                        {VARIANTS.map(result)}
                    </div>
                ) : (
                    <div {...zone("background:both")} aria-label="Background for ×1 and ×4" className={cn(zone("background:both").className, "grid min-h-[200px] place-items-center p-6 text-center")}>
                        <div className="flex flex-col items-center gap-1.5">
                            <ArrowDownToLineIcon className="mb-1 size-7 text-muted-foreground" />
                            <span className="font-medium">{lift ? `Drop page ${(pageOf(lift.pageId)?.position ?? 0) + 1} here` : "Drag the background page here"}</span>
                            <span className="max-w-[34ch] text-xs text-muted-foreground">
                                It becomes the background of ×1 and ×4. You can then give ×4 its own background and add overlays.
                            </span>
                        </div>
                    </div>
                )}
                {notice && (
                    <div data-layers-notice role="status" className="flex animate-in items-center gap-3 rounded-lg bg-foreground py-1.5 pr-1.5 pl-3.5 text-sm text-background duration-200 fade-in slide-in-from-bottom-1">
                        <span className="flex-1">{notice.text}</span>
                        <button
                            type="button"
                            onClick={() => { onChange(notice.undo); setNotice(null) }}
                            className="rounded-md bg-background/15 px-2.5 py-1 font-medium hover:bg-background/25"
                        >
                            Undo
                        </button>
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
