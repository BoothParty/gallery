import { createContext, use, useEffect, useRef, useState, type ComponentProps, type ReactNode } from "react"
import { createPortal } from "react-dom"
import {
    DndContext,
    DragOverlay,
    KeyboardSensor,
    MouseSensor,
    TouchSensor,
    closestCenter,
    pointerWithin,
    useDraggable,
    useDroppable,
    useSensor,
    useSensors,
    type ClientRect,
    type CollisionDetection,
    type DragEndEvent,
    type DragStartEvent,
    type DropAnimation,
    type KeyboardCoordinateGetter,
    type MouseSensorOptions,
    type SensorProps,
    type Translate,
} from "@dnd-kit/core"

import type { FrameSlot } from "@/components/frames/frame-rules"
import type { FrameLayer, FrameVariant } from "@/components/frames/types"
import { prefersReducedMotion } from "@/lib/motion"
import { cn } from "@/lib/utils"

/** A page picked up, by the pointer, a finger, the keyboard or a click, and the cell it comes from if it was already placed. */
export type Lift = { pageId: number; from: FrameSlot | null }

/** `background:x1`, or `background:both` for both variants. */
export type DropKey = `${FrameLayer}:${FrameVariant | "both"}`

type PageDrag = ReturnType<typeof usePageDrag>

const PageDragContext = createContext<PageDrag | null>(null)

const sameLift = (a: Lift | null, b: Lift) =>
    a?.pageId === b.pageId && a.from?.layer === b.from?.layer && a.from?.variants.join() === b.from?.variants.join()

/**
 * The mouse sensor, also following the move that starts a drag: dnd-kit only follows the moves after it, so a quick
 * flick let go before the next move would drop the page back where it was picked up.
 */
export class FlickMouseSensor extends MouseSensor {
    constructor(props: SensorProps<MouseSensorOptions>) {
        let pointer: Translate | null = null
        const follow = (event: MouseEvent) => {
            pointer = { x: event.clientX, y: event.clientY }
        }
        const stop = () => document.removeEventListener("mousemove", follow, true)
        document.addEventListener("mousemove", follow, true)

        super({
            ...props,
            onStart: (coordinates) => {
                props.onStart(coordinates)
                if (pointer) {
                    props.onMove(pointer)
                }
            },
            onEnd: () => { stop(); props.onEnd() },
            onCancel: () => { stop(); props.onCancel() },
        })
    }
}

const ARROWS: Record<string, Translate> = { ArrowLeft: { x: -1, y: 0 }, ArrowRight: { x: 1, y: 0 }, ArrowUp: { x: 0, y: -1 }, ArrowDown: { x: 0, y: 1 } }
const centerOf = (rect: ClientRect): Translate => ({ x: rect.left + rect.width / 2, y: rect.top + rect.height / 2 })

/** The arrow keys jump to the closest target that way, rather than moving the page a few pixels. */
const toNextTarget: KeyboardCoordinateGetter = (event, { currentCoordinates, context: { collisionRect, droppableRects } }) => {
    const arrow = ARROWS[event.code]
    if (!arrow || !collisionRect) {
        return
    }
    event.preventDefault()

    const from = centerOf(collisionRect)
    const distance = (to: Translate) => Math.hypot(to.x - from.x, to.y - from.y)
    const [to] = [...droppableRects.values()]
        .map(centerOf)
        .filter((center) => (center.x - from.x) * arrow.x + (center.y - from.y) * arrow.y > 1)
        .sort((a, b) => distance(a) - distance(b))

    return to ? { x: currentCoordinates.x + to.x - from.x, y: currentCoordinates.y + to.y - from.y } : currentCoordinates
}

/** The target under the pointer or the finger; for the keyboard, which has no pointer, the closest one. */
const targetUnder: CollisionDetection = (args) => (args.pointerCoordinates ? pointerWithin(args) : closestCenter(args))

/** The placed page a page dropped on `key` becomes: in its own cell, or in the one spanning both variants once they share it. */
const landedSlot = (key: DropKey) =>
    document.querySelector(`[data-cell="${key}"] [data-slot]`) ?? document.querySelector(`[data-cell="${key.split(":")[0]}:both"] [data-slot]`)

/**
 * The page picked up, and what picking and dropping does: `onDrop` gets the target, or null for a page let go
 * elsewhere, which leaves its cell. Render the targets and pages inside a `PageDragArea` given its result.
 */
export function usePageDrag(onDrop: (key: DropKey | null, lift: Lift) => void) {
    const [lift, setLift] = useState<Lift | null>(null)
    const [dragging, setDragging] = useState(false)
    const landing = useRef<DropKey | null>(null)

    // Escape puts a picked page back without closing the sheet, which leaves an Escape already handled alone. A drag
    // is cancelled by its sensor.
    useEffect(() => {
        if (!lift) {
            return
        }
        const cancel = (event: KeyboardEvent) => {
            if (event.key === "Escape") {
                event.preventDefault()
                if (!dragging) {
                    setLift(null)
                }
            }
        }
        window.addEventListener("keydown", cancel, true)

        return () => window.removeEventListener("keydown", cancel, true)
    }, [lift, dragging])

    return {
        lift,
        dragging,
        landing,
        /** A click on a page picks it up, or puts it back. */
        pick: (picked: Lift) => setLift((current) => (sameLift(current, picked) ? null : picked)),
        /** A click on a target drops the page picked up there. */
        drop: (key: DropKey) => {
            if (lift) {
                onDrop(key, lift)
                setLift(null)
            }
        },
        onDragStart: ({ active }: DragStartEvent) => {
            setLift(active.data.current as Lift)
            setDragging(true)
        },
        onDragEnd: ({ active, over }: DragEndEvent) => {
            landing.current = (over?.data.current?.key as DropKey | undefined) ?? null
            setLift(null)
            setDragging(false)
            onDrop(landing.current, active.data.current as Lift)
        },
        onDragCancel: () => {
            landing.current = null
            setLift(null)
            setDragging(false)
        },
    }
}

type PageDragAreaProps = {
    drag: PageDrag
    /** What follows the pointer: the page's thumbnail. */
    ghost: (pageId: number) => ReactNode
    children: ReactNode
}

/** Where pages are dragged with the mouse, a finger held still a moment, or the keyboard (Space or Enter, then the arrows). */
export function PageDragArea({ drag, ghost, children }: PageDragAreaProps) {
    const sensors = useSensors(
        useSensor(FlickMouseSensor, { activationConstraint: { distance: 5 } }),
        // A finger has to rest on a page before it drags, so that swiping still scrolls the sheet.
        useSensor(TouchSensor, { activationConstraint: { delay: 250, tolerance: 8 } }),
        useSensor(KeyboardSensor, { coordinateGetter: toNextTarget }),
    )

    // The ghost flies into the cell it was dropped on, or fades where it was let go.
    const dropAnimation: DropAnimation = {
        duration: 260,
        easing: "cubic-bezier(.2,.8,.2,1)",
        sideEffects: null,
        keyframes: ({ transform: { initial }, dragOverlay: { rect } }) => {
            const from = `translate3d(${initial.x}px, ${initial.y}px, 0)`
            const slot = drag.landing.current && landedSlot(drag.landing.current)

            if (!slot) {
                return [{ opacity: 1, transform: from }, { opacity: 0, transform: `${from} scale(0.6)` }]
            }
            const to = slot.getBoundingClientRect()

            return [
                { transform: from },
                { transform: `translate3d(${initial.x + to.left - rect.left}px, ${initial.y + to.top - rect.top}px, 0) scale(${to.width / rect.width})` },
            ]
        },
    }

    return (
        <PageDragContext value={drag}>
            <DndContext
                sensors={sensors}
                collisionDetection={targetUnder}
                onDragStart={drag.onDragStart}
                onDragEnd={drag.onDragEnd}
                onDragCancel={drag.onDragCancel}
            >
                {children}
                {createPortal(
                    <DragOverlay dropAnimation={prefersReducedMotion() ? null : dropAnimation} className="cursor-grabbing" style={{ transformOrigin: "0 0" }}>
                        {drag.dragging && drag.lift && (
                            <div className="scale-[1.04] overflow-hidden rounded-sm shadow-2xl ring-2 ring-foreground motion-safe:-rotate-2">
                                {ghost(drag.lift.pageId)}
                            </div>
                        )}
                    </DragOverlay>,
                    document.body,
                )}
            </DndContext>
        </PageDragContext>
    )
}

function usePageDragContext(): PageDrag {
    const drag = use(PageDragContext)
    if (!drag) {
        throw new Error("Pages and targets are dragged inside a PageDragArea.")
    }

    return drag
}

type DraggablePageProps = Omit<ComponentProps<"button">, "id" | "onClick"> & {
    /** Unique among the pages dragged, and read out by screen readers: "Page 2". */
    id: string
    lift: Lift
}

/** A page that is dragged, or clicked to be picked up. Its `data-dragging` is set while it is dragged. */
export function DraggablePage({ id, lift, className, ...props }: DraggablePageProps) {
    const { pick } = usePageDragContext()
    const { setNodeRef, attributes, listeners, isDragging } = useDraggable({ id, data: lift })

    return (
        <button
            ref={setNodeRef}
            type="button"
            {...attributes}
            {...listeners}
            {...props}
            data-dragging={isDragging || undefined}
            onClick={() => pick(lift)}
            className={cn("cursor-grab touch-manipulation select-none [-webkit-touch-callout:none]", className)}
        />
    )
}

type DropTargetProps = Omit<ComponentProps<"div">, "onClick" | "onKeyDown"> & {
    dropKey: DropKey
    /** Also the target's name in what screen readers announce during a drag. */
    "aria-label": string
}

/** Where a page is dropped, or clicked (Enter or Space from the keyboard) once a page is picked up. */
export function DropTarget({ dropKey, className, ...props }: DropTargetProps) {
    const { lift, drop } = usePageDragContext()
    const { setNodeRef, isOver } = useDroppable({ id: props["aria-label"], data: { key: dropKey } })

    return (
        <div
            ref={setNodeRef}
            data-drop={dropKey}
            role="button"
            tabIndex={0}
            onClick={(event) => {
                event.stopPropagation()
                drop(dropKey)
            }}
            onKeyDown={(event) => {
                if (lift && (event.key === "Enter" || event.key === " ")) {
                    event.preventDefault()
                    drop(dropKey)
                }
            }}
            {...props}
            className={cn(
                "rounded-lg border-[1.5px] border-dashed outline-none transition-[background-color,border-color,transform] duration-150 focus-visible:ring-2 focus-visible:ring-ring",
                lift && "border-foreground/40",
                isOver && "scale-[1.02] border-solid border-foreground bg-muted",
                className,
            )}
        />
    )
}
