import { useRef, useState } from "react"
import { router, usePage } from "@inertiajs/react"
import {
    DndContext,
    KeyboardSensor,
    TouchSensor,
    closestCenter,
    useSensor,
    useSensors,
    type DragEndEvent,
} from "@dnd-kit/core"
import { restrictToVerticalAxis } from "@dnd-kit/modifiers"
import { SortableContext, arrayMove, sortableKeyboardCoordinates, useSortable, verticalListSortingStrategy } from "@dnd-kit/sortable"
import { GripVerticalIcon, PlusIcon, XIcon } from "lucide-react"

import { FrameColorSwatch } from "@/components/frames/frame-color-swatch"
import { framesBackToReview, plural } from "@/components/frames/frame-rules"
import { FlickMouseSensor } from "@/components/frames/page-drag"
import type { FrameData } from "@/components/frames/types"
import { useFrameOptions } from "@/components/frames/use-frame-options"
import { Button } from "@/components/ui/button"
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from "@/components/ui/dialog"
import { Input } from "@/components/ui/input"
import { cn } from "@/lib/utils"

export type FrameOptionKind = "category" | "color" | "theme"

const TEXTS: Record<FrameOptionKind, { title: string, add: string }> = {
    category: { title: "Events", add: "Add an event" },
    color: { title: "Colours", add: "Add a colour" },
    theme: { title: "Themes", add: "Add a theme" },
}

/** What the toast calls a list once saved. */
export const frameOptionsTitle = (kind: FrameOptionKind) => TEXTS[kind].title

const DEFAULT_HEX = "#999999"

/** A row of the draft: an option already saved (with its id) or one just added (with a key only). */
type DraftRow = { key: string, id?: number, label: string, hex: string, help: string, sampleFrame: string }

/** Edits the list of events, colours or themes; open while `kind` is set. */
export function FrameOptionsDialog({ kind, onClose }: { kind: FrameOptionKind | null, onClose: () => void }) {
    // The last kind stays on screen while the dialog fades out.
    const [shown, setShown] = useState(kind)
    // Escape cancels a keyboard drag, and must leave the dialog and its draft alone.
    const [dragging, setDragging] = useState(false)
    const close = () => {
        setDragging(false)
        onClose()
    }

    if (kind && kind !== shown) {
        setShown(kind)
    }

    return (
        <Dialog
            open={kind !== null}
            onOpenChange={(isOpen) => !isOpen && close()}
        >
            <DialogContent onEscapeKeyDown={(event) => dragging && event.preventDefault()}>
                {shown && <FrameOptionsForm kind={shown} onClose={close} onDraggingChange={setDragging} />}
            </DialogContent>
        </Dialog>
    )
}

type FrameOptionsFormProps = { kind: FrameOptionKind, onClose: () => void, onDraggingChange: (dragging: boolean) => void }

function FrameOptionsForm({ kind, onClose, onDraggingChange }: FrameOptionsFormProps) {
    const options = useFrameOptions()
    const { frames } = usePage<{ frames: FrameData[] }>().props
    const saved = ({ category: options.categories, color: options.colors, theme: options.themes })[kind]
    const isColor = kind === "color"
    // A theme is illustrated by a frame of the library, or one already chosen since unpublished.
    const sampleFrames = [...frames]
        .filter((frame) => frame.status === "published" || options.themes.some((theme) => theme.sample_frame === frame.id))
        .sort((a, b) => a.name.localeCompare(b.name))

    const nextKey = useRef(0)
    const [draft, setDraft] = useState<DraftRow[]>(() => saved.map((option) => ({
        key: `id-${option.id}`,
        id: option.id,
        label: option.label,
        hex: "hex" in option ? option.hex : DEFAULT_HEX,
        help: "help" in option ? option.help ?? "" : "",
        sampleFrame: "sample_frame" in option ? option.sample_frame ?? "" : "",
    })))
    // The ids of the list as saved when the draft started: the server refuses the save if it changed since.
    const [base] = useState(() => saved.map((option) => option.id))
    const [freshKey, setFreshKey] = useState<string | null>(null)
    const [saving, setSaving] = useState(false)
    const [errors, setErrors] = useState<Record<string, string>>({})

    const sensors = useSensors(
        useSensor(FlickMouseSensor, { activationConstraint: { distance: 5 } }),
        useSensor(TouchSensor, { activationConstraint: { delay: 250, tolerance: 8 } }),
        useSensor(KeyboardSensor, { coordinateGetter: sortableKeyboardCoordinates }),
    )

    const keptIds = new Set(draft.flatMap((row) => row.id === undefined ? [] : [row.id]))
    const removedIds = saved.filter((option) => !keptIds.has(option.id)).map((option) => option.id)
    const backToReview = framesBackToReview(frames, kind, removedIds)

    const edit = (key: string, changes: Partial<DraftRow>) => {
        setDraft((rows) => rows.map((row) => row.key === key ? { ...row, ...changes } : row))
        setErrors({})
    }

    const add = () => {
        const key = `new-${nextKey.current++}`

        setDraft((rows) => [...rows, { key, label: "", hex: DEFAULT_HEX, help: "", sampleFrame: "" }])
        setFreshKey(key)
    }

    const remove = (key: string) => {
        setDraft((rows) => rows.filter((row) => row.key !== key))
        setErrors({})
    }

    // Errors come by row index, so they would stay under the wrong rows once the rows move.
    const reorder = ({ active, over }: DragEndEvent) => {
        onDraggingChange(false)
        if (over && active.id !== over.id) {
            setDraft((rows) => arrayMove(rows, rows.findIndex((row) => row.key === active.id), rows.findIndex((row) => row.key === over.id)))
            setErrors({})
        }
    }

    const save = () => {
        const body = draft.map((row) => ({
            ...(row.id === undefined ? {} : { id: row.id }),
            label: row.label,
            ...(isColor ? { hex: row.hex.trim().toLowerCase() } : {}),
            ...(kind === "category" ? { help: row.help } : {}),
            ...(kind === "theme" ? { sample_frame: row.sampleFrame || null } : {}),
        }))

        router.put(route("admin.frame-options.update", { kind }), { options: body, base }, {
            preserveScroll: true,
            only: ["frames", "options"],
            onStart: () => setSaving(true),
            onSuccess: onClose,
            onError: setErrors,
            onFinish: () => setSaving(false),
        })
    }

    return (
        <>
            <DialogHeader>
                <DialogTitle>{TEXTS[kind].title}</DialogTitle>
                <DialogDescription>The values frames can carry, in the order shown everywhere.</DialogDescription>
            </DialogHeader>
            <DndContext
                sensors={sensors}
                collisionDetection={closestCenter}
                modifiers={[restrictToVerticalAxis]}
                autoScroll={{ threshold: { x: 0, y: 0.2 } }}
                onDragStart={() => onDraggingChange(true)}
                onDragEnd={reorder}
                onDragCancel={() => onDraggingChange(false)}
            >
                <SortableContext items={draft.map((row) => row.key)} strategy={verticalListSortingStrategy}>
                    <ul className="max-h-[50vh] divide-y overflow-x-hidden overflow-y-auto rounded-lg border">
                        {draft.map((row, index) => (
                            <OptionRow
                                key={row.key}
                                row={row}
                                kind={kind}
                                sampleFrames={sampleFrames}
                                autoFocus={row.key === freshKey}
                                errors={[errors[`options.${index}.label`], errors[`options.${index}.hex`], errors[`options.${index}.help`], errors[`options.${index}.sample_frame`], errors[`options.${index}.id`]].filter(Boolean)}
                                onChange={(changes) => edit(row.key, changes)}
                                onRemove={() => remove(row.key)}
                            />
                        ))}
                    </ul>
                </SortableContext>
            </DndContext>
            <Button type="button" variant="ghost" size="sm" className="self-start" onClick={add}>
                <PlusIcon />
                {TEXTS[kind].add}
            </Button>
            {errors.options && <p className="text-sm text-destructive">{errors.options}</p>}
            {backToReview > 0 && (
                <p data-back-to-review className="text-sm text-muted-foreground">
                    {backToReview === 1 ? "1 frame goes back to review." : `${backToReview} frames go back to review.`}
                </p>
            )}
            <div className="flex justify-end gap-2">
                <Button type="button" variant="outline" onClick={onClose}>
                    Cancel
                </Button>
                <Button type="button" disabled={saving} onClick={save}>
                    Save
                </Button>
            </div>
        </>
    )
}

type OptionRowProps = {
    row: DraftRow
    kind: FrameOptionKind
    sampleFrames: FrameData[]
    autoFocus: boolean
    errors: string[]
    onChange: (changes: Partial<DraftRow>) => void
    onRemove: () => void
}

function OptionRow({ row, kind, sampleFrames, autoFocus, errors, onChange, onRemove }: OptionRowProps) {
    const isColor = kind === "color"
    const { attributes, listeners, setNodeRef, setActivatorNodeRef, transform, transition, isDragging } = useSortable({ id: row.key })
    const picker = useRef<HTMLInputElement>(null)
    const hasValidHex = /^#[0-9a-f]{6}$/i.test(row.hex.trim())
    const name = row.label.trim() || "new option"

    return (
        <li
            ref={setNodeRef}
            data-option-row={row.label}
            style={{ transform: transform ? `translate3d(${transform.x}px, ${transform.y}px, 0)` : undefined, transition }}
            className={cn("flex flex-col gap-1 px-2 py-2", isDragging && "relative z-10 bg-card shadow-md")}
        >
            <div className="flex items-center gap-2">
                <button
                    type="button"
                    ref={setActivatorNodeRef}
                    {...attributes}
                    {...listeners}
                    aria-label={`Reorder ${name}`}
                    className="cursor-grab touch-none rounded p-1 text-muted-foreground hover:text-foreground"
                >
                    <GripVerticalIcon className="size-4" />
                </button>
                {isColor && (
                    <>
                        <button
                            type="button"
                            aria-label={`Pick the colour of ${name}`}
                            className="shrink-0 rounded-full"
                            onClick={() => picker.current?.click()}
                        >
                            <FrameColorSwatch decorative hex={hasValidHex ? row.hex.trim() : DEFAULT_HEX} label={row.label} className="size-6" />
                        </button>
                        <input
                            ref={picker}
                            type="color"
                            tabIndex={-1}
                            aria-hidden
                            value={hasValidHex ? row.hex.trim().toLowerCase() : DEFAULT_HEX}
                            onChange={(event) => onChange({ hex: event.target.value })}
                            className="sr-only"
                        />
                    </>
                )}
                <Input
                    aria-label={`Name of ${name}`}
                    autoFocus={autoFocus}
                    value={row.label}
                    onChange={(event) => onChange({ label: event.target.value })}
                    className="min-w-0 flex-1"
                />
                {isColor && (
                    <Input
                        aria-label="Hex code"
                        value={row.hex}
                        onChange={(event) => onChange({ hex: event.target.value })}
                        className="w-28 font-mono"
                    />
                )}
                <Button type="button" variant="ghost" size="icon-sm" aria-label={`Remove ${name}`} onClick={onRemove}>
                    <XIcon />
                </Button>
            </div>
            {kind === "category" && (
                <Input
                    aria-label={`Help for ${name}`}
                    placeholder="Help shown to clients, e.g. Ceremony, cocktail, party"
                    value={row.help}
                    onChange={(event) => onChange({ help: event.target.value })}
                    className="ml-8 w-auto text-[13px]"
                />
            )}
            {kind === "theme" && (
                <select
                    aria-label={`Sample frame of ${name}`}
                    value={row.sampleFrame}
                    onChange={(event) => onChange({ sampleFrame: event.target.value })}
                    className="ml-8 h-9 rounded-md border border-input bg-transparent px-2 text-[13px] shadow-xs"
                >
                    <option value="">No sample frame</option>
                    {sampleFrames.map((frame) => (
                        <option key={frame.id} value={frame.id}>{frame.name}</option>
                    ))}
                </select>
            )}
            {errors.map((message) => (
                <p key={message} className="pl-8 text-sm text-destructive">{message}</p>
            ))}
        </li>
    )
}
