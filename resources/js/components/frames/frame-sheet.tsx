import { useEffect, useRef, useState } from "react"
import { usePage } from "@inertiajs/react"
import { ArrowUpRightIcon } from "lucide-react"

import { FrameColorSwatch } from "@/components/frames/frame-color-swatch"
import { FrameLayers } from "@/components/frames/frame-layers"
import { CATEGORIES, CATEGORY_LABELS, ORIENTATION_LABELS, canBePublished } from "@/components/frames/frame-rules"
import { pill, segment } from "@/components/frames/frame-ui"
import type { ColorOption, FrameChange, FrameData, ThemeOption } from "@/components/frames/types"
import { Button } from "@/components/ui/button"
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
    if (frame.color === null) {
        return "Pick a colour."
    }
    if (frame.theme === null) {
        return "Pick a theme."
    }

    return "Pick a background page."
}

/** Everything an admin sets on one frame: its name, the background and overlay pages of each variant, categories, format and visibility. */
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

function FrameSheetBody({ frame, onClose, onChange, saving, onPublish, onIgnore, onRequeue }: FrameSheetProps & { frame: FrameData }) {
    const publishable = canBePublished(frame)
    const { colors, themes } = usePage<{ colors: ColorOption[]; themes: ThemeOption[] }>().props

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
                <FrameLayers frame={frame} onChange={onChange} />

                <section className="flex flex-col gap-3">
                    <span className={sectionLabel}>Categories</span>
                    <div className="flex flex-wrap gap-1.5">
                        {CATEGORIES.map((category) => {
                            const active = frame.categories.includes(category)

                            return (
                                <button
                                    key={category}
                                    type="button"
                                    data-category-toggle={category}
                                    aria-pressed={active}
                                    onClick={() => onChange(active ? { remove_category: category } : { add_category: category })}
                                    className={pill(active)}
                                >
                                    {CATEGORY_LABELS[category]}
                                </button>
                            )
                        })}
                    </div>
                </section>

                <section className="flex flex-col gap-3">
                    <span className={sectionLabel}>Colour</span>
                    <div className="flex flex-wrap gap-2.5">
                        {colors.map((color) => {
                            const active = frame.color === color.value

                            return (
                                <button
                                    key={color.value}
                                    type="button"
                                    data-color-option={color.value}
                                    aria-pressed={active}
                                    aria-label={color.label}
                                    title={color.label}
                                    onClick={() => !active && onChange({ color: color.value })}
                                    className="rounded-full p-0.5 focus-visible:outline-2 focus-visible:outline-ring"
                                >
                                    <FrameColorSwatch hex={color.hex} label={color.label} active={active} className="size-7" />
                                </button>
                            )
                        })}
                    </div>
                </section>

                <section className="flex flex-col gap-3">
                    <span className={sectionLabel}>Theme</span>
                    <div className="flex flex-wrap gap-1.5">
                        {themes.map((theme) => {
                            const active = frame.theme === theme.value

                            return (
                                <button
                                    key={theme.value}
                                    type="button"
                                    data-theme-option={theme.value}
                                    aria-pressed={active}
                                    onClick={() => !active && onChange({ theme: theme.value })}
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
