import { useEffect, useRef, useState } from "react"
import { ArrowUpRightIcon, ChevronDownIcon, CopyIcon } from "lucide-react"

import { FrameColorButton } from "@/components/frames/frame-color-swatch"
import { FrameLayers } from "@/components/frames/frame-layers"
import { ORIENTATION_LABELS, canBePublished, toggleOption } from "@/components/frames/frame-rules"
import { pill, segment } from "@/components/frames/frame-ui"
import type { FrameChange, FrameData } from "@/components/frames/types"
import { useFrameOptions } from "@/components/frames/use-frame-options"
import { useFramePages } from "@/components/frames/use-frame-pages"
import { Button } from "@/components/ui/button"
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from "@/components/ui/dropdown-menu"
import { Input } from "@/components/ui/input"
import { Sheet, SheetContent, SheetDescription, SheetFooter, SheetHeader, SheetTitle } from "@/components/ui/sheet"
import { cn } from "@/lib/utils"

type FrameSheetProps = {
    frame: FrameData | null
    onClose: () => void
    /** Saves a change of this frame. */
    onChange: (change: FrameChange) => void
    /** Changes still on their way to the server. */
    saving: boolean
    onPublish: (frame: FrameData) => void
    onIgnore: (frame: FrameData, message?: string) => void
    onRequeue: (frame: FrameData) => void
    /** Copies the frame, and its Canva design too with `withCanva`. */
    onDuplicate: (frame: FrameData, withCanva: boolean) => void
    /** A copy on its way to the server, or to Canva. */
    duplicating: boolean
    /** Whether Canva can copy the design. */
    canvaConnected: boolean
}

const EYEBROWS = {
    pending: "New Canva design · to review",
    published: "Library frame",
    ignored: "Ignored design",
} as const

const sectionLabel = "text-xs font-medium tracking-wide text-muted-foreground uppercase"

/** What stops this frame from being published, said as an instruction; same order as `warningFor()`. */
function footerHint(frame: FrameData): string {
    if (frame.categories.length === 0) {
        return "Pick at least one category."
    }
    if (frame.colors.length === 0) {
        return "Pick a colour."
    }
    if (frame.themes.length === 0) {
        return "Pick a theme."
    }

    return "Pick a background page."
}

/** Everything an admin sets on one frame: its name, the background and overlay pages of each variant, categories, colours, themes, format and visibility. */
export function FrameSheet(props: FrameSheetProps) {
    const { frame, onClose } = props

    return (
        <Sheet open={frame !== null} onOpenChange={(open) => !open && onClose()}>
            {/* Same variant prefixes as SheetContent's own widths, so tailwind-merge replaces them. */}
            <SheetContent className="gap-0 overflow-y-auto data-[side=right]:w-full data-[side=right]:sm:max-w-[620px]">
                {frame && <FrameSheetBody key={frame.id} {...props} frame={frame} />}
            </SheetContent>
        </Sheet>
    )
}

function FrameSheetBody({ frame, onClose, onChange, saving, onPublish, onIgnore, onRequeue, onDuplicate, duplicating, canvaConnected }: FrameSheetProps & { frame: FrameData }) {
    const publishable = canBePublished(frame)
    const { categories, colors, themes } = useFrameOptions()
    const { pages, status: pagesStatus } = useFramePages(frame)

    // Typed freely, saved once the field is left: an empty name gives the saved one back.
    const [name, setName] = useState(frame.name)
    useEffect(() => setName(frame.name), [frame.name])

    const saveName = () => {
        const trimmed = name.trim()

        if (trimmed === "" || trimmed === frame.name) {
            setName(frame.name)
        } else {
            onChange({ name: trimmed })
        }
    }

    // Closing the sheet with the field still focused does not blur it.
    const saveNameRef = useRef(saveName)
    saveNameRef.current = saveName
    useEffect(() => () => saveNameRef.current(), [])

    return (
        <>
            <SheetHeader className="gap-3 border-b px-6 py-5">
                <div className="flex items-center gap-3 pr-8">
                    <SheetDescription className="flex-1 text-xs">{EYEBROWS[frame.status]}</SheetDescription>
                    <span data-saving={saving} className="text-xs text-muted-foreground">{saving ? "Saving…" : "Saved"}</span>
                    <DropdownMenu>
                        <DropdownMenuTrigger asChild>
                            <Button size="sm" variant="outline" disabled={duplicating}>
                                <CopyIcon /> {duplicating ? "Duplicating…" : "Duplicate"} <ChevronDownIcon />
                            </Button>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent align="end" className="w-72">
                            <DropdownMenuItem className="flex-col items-start gap-0.5" onSelect={() => onDuplicate(frame, false)}>
                                <span className="font-medium">Duplicate the frame</span>
                                <span className="text-xs text-muted-foreground">Same Canva design, to use other pages of it.</span>
                            </DropdownMenuItem>
                            <DropdownMenuItem className="flex-col items-start gap-0.5" disabled={!canvaConnected} onSelect={() => onDuplicate(frame, true)}>
                                <span className="font-medium">Duplicate with the Canva design</span>
                                <span className="text-xs text-muted-foreground">
                                    {canvaConnected ? "Also copies the design in Canva, to edit it on its own." : "Connect Canva to copy the design."}
                                </span>
                            </DropdownMenuItem>
                        </DropdownMenuContent>
                    </DropdownMenu>
                    <a
                        href={frame.canva.edit_url}
                        target="_blank"
                        rel="noopener"
                        className="inline-flex items-center gap-1 text-xs underline-offset-4 hover:underline"
                    >
                        Open in Canva <ArrowUpRightIcon className="size-3" />
                    </a>
                </div>
                <SheetTitle className="sr-only">{frame.name}</SheetTitle>
                <Input
                    aria-label="Frame name"
                    value={name}
                    onChange={(event) => setName(event.target.value)}
                    onBlur={saveName}
                    onKeyDown={(event) => event.key === "Enter" && event.currentTarget.blur()}
                    className="h-10 text-lg font-medium"
                />
                <span className="text-xs text-muted-foreground">
                    Canva · “{frame.canva.title}” · {frame.width} × {frame.height} px
                </span>
            </SheetHeader>

            <div className="flex flex-col gap-7 px-6 py-6">
                <FrameLayers frame={{ ...frame, pages }} pagesStatus={pagesStatus} onChange={onChange} />

                <section className="flex flex-col gap-3">
                    <span className={sectionLabel}>Categories</span>
                    <div className="flex flex-wrap gap-1.5">
                        {categories.map((category) => {
                            const active = frame.categories.includes(category.id)

                            return (
                                <button
                                    key={category.id}
                                    type="button"
                                    data-category-toggle={category.id}
                                    data-option-label={category.label}
                                    aria-pressed={active}
                                    onClick={() => onChange(toggleOption(frame, "category", category.id))}
                                    className={pill(active)}
                                >
                                    {category.label}
                                </button>
                            )
                        })}
                    </div>
                </section>

                <section className="flex flex-col gap-3">
                    <span className={sectionLabel}>Colours</span>
                    <div className="flex flex-wrap gap-1.5">
                        {colors.map((color) => {
                            const active = frame.colors.includes(color.id)

                            return (
                                <FrameColorButton
                                    key={color.id}
                                    data-color-option={color.id}
                                    data-option-label={color.label}
                                    hex={color.hex}
                                    label={color.label}
                                    active={active}
                                    onClick={() => onChange(toggleOption(frame, "color", color.id))}
                                />
                            )
                        })}
                    </div>
                </section>

                <section className="flex flex-col gap-3">
                    <span className={sectionLabel}>Themes</span>
                    <div className="flex flex-wrap gap-1.5">
                        {themes.map((theme) => {
                            const active = frame.themes.includes(theme.id)

                            return (
                                <button
                                    key={theme.id}
                                    type="button"
                                    data-theme-option={theme.id}
                                    data-option-label={theme.label}
                                    aria-pressed={active}
                                    onClick={() => onChange(toggleOption(frame, "theme", theme.id))}
                                    className={pill(active)}
                                >
                                    {theme.label}
                                </button>
                            )
                        })}
                    </div>
                </section>

                <section className="grid gap-6 sm:grid-cols-2">
                    <div className="flex flex-col gap-2.5">
                        <span className={sectionLabel}>Format</span>
                        <div className="inline-flex w-fit rounded-md bg-muted p-0.5">
                            {(["portrait", "landscape"] as const).map((orientation) => (
                                <button
                                    key={orientation}
                                    type="button"
                                    aria-pressed={frame.orientation === orientation}
                                    className={segment(frame.orientation === orientation, "flex-1 rounded px-2.5 py-1 text-xs whitespace-nowrap")}
                                    onClick={() => onChange({ orientation })}
                                >
                                    {ORIENTATION_LABELS[orientation]}
                                </button>
                            ))}
                        </div>
                    </div>
                    <div className="flex flex-col gap-2.5">
                        <span className={sectionLabel}>Client catalogue</span>
                        <div className="flex items-start gap-3">
                            <button
                                type="button"
                                aria-pressed={!frame.hidden}
                                aria-label="Visible in the client catalogue"
                                onClick={() => onChange({ hidden: !frame.hidden })}
                                className={cn(
                                    "relative mt-0.5 h-5.5 w-9.5 shrink-0 rounded-full transition-colors",
                                    frame.hidden ? "bg-foreground/20" : "bg-foreground",
                                )}
                            >
                                <span
                                    className={cn(
                                        "absolute top-0.75 size-4 rounded-full bg-background shadow-xs transition-[left]",
                                        frame.hidden ? "left-0.75" : "left-4.75",
                                    )}
                                />
                            </button>
                            <span className="flex flex-col">
                                <span className="text-sm">{frame.hidden ? "Hidden from clients" : "Visible in the catalogue"}</span>
                                <span className="text-xs text-muted-foreground">
                                    {frame.hidden ? "Only admins can see it." : "Clients can see and pick this frame."}
                                </span>
                            </span>
                        </div>
                    </div>
                </section>
            </div>

            <SheetFooter className="mt-auto flex-row items-center gap-3 border-t px-6 py-4">
                {frame.status === "pending" && (
                    <>
                        <Button variant="ghost" onClick={() => { onIgnore(frame); onClose() }}>Ignore this design</Button>
                        <span className="flex-1 text-right text-xs text-muted-foreground">
                            {publishable ? "" : footerHint(frame)}
                        </span>
                        <Button disabled={!publishable || saving} onClick={() => { onPublish(frame); onClose() }}>Publish to library</Button>
                    </>
                )}
                {frame.status === "published" && (
                    <>
                        <Button variant="ghost" onClick={() => { onIgnore(frame, `“${frame.name}” removed from the library`); onClose() }}>
                            Remove from library
                        </Button>
                        <span className="flex-1" />
                        <Button onClick={onClose}>Done</Button>
                    </>
                )}
                {frame.status === "ignored" && (
                    <>
                        <span className="flex-1 text-xs text-muted-foreground">This design is not offered to clients.</span>
                        <Button variant="outline" onClick={() => { onRequeue(frame); onClose() }}>Back to review</Button>
                    </>
                )}
            </SheetFooter>
        </>
    )
}
