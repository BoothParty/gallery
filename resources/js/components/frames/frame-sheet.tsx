import { useState } from "react"
import { ArrowUpRightIcon } from "lucide-react"

import { FramePreview } from "@/components/frames/frame-preview"
import {
    CATEGORIES,
    CATEGORY_LABELS,
    LAYER_LABELS,
    LAYERS,
    ORIENTATION_LABELS,
    VARIANT_LABELS,
    VARIANTS,
    assignPage,
    backgroundPage,
    canBePublished,
    missingVariants,
    rolesOf,
    withRules,
} from "@/components/frames/frame-rules"
import type { FrameData, FrameVariant } from "@/components/frames/types"
import { Button } from "@/components/ui/button"
import { Input } from "@/components/ui/input"
import { Sheet, SheetContent, SheetDescription, SheetFooter, SheetHeader, SheetTitle } from "@/components/ui/sheet"
import { cn } from "@/lib/utils"

type FrameSheetProps = {
    frame: FrameData | null
    onClose: () => void
    onChange: (frame: FrameData) => void
    onPublish: (frame: FrameData) => void
    onIgnore: (frame: FrameData, message?: string) => void
    onRequeue: (frame: FrameData) => void
}

const EYEBROWS = {
    pending: "New Canva design · to review",
    published: "Library frame",
    ignored: "Ignored design",
} as const

const segment = (active: boolean) => cn(
    "flex-1 rounded px-2.5 py-1 text-xs whitespace-nowrap",
    active ? "bg-card shadow-xs" : "text-muted-foreground hover:text-foreground",
)

const sectionLabel = "text-xs font-medium tracking-wide text-muted-foreground uppercase"

/** Everything an admin sets on one frame: its name, the background and overlay pages of each variant, categories, format and visibility. */
export function FrameSheet({ frame, onClose, onChange, onPublish, onIgnore, onRequeue }: FrameSheetProps) {
    return (
        <Sheet open={frame !== null} onOpenChange={(open) => !open && onClose()}>
            {/* Same variant prefixes as SheetContent's own widths, so tailwind-merge replaces them. */}
            <SheetContent className="gap-0 overflow-y-auto data-[side=right]:w-full data-[side=right]:sm:max-w-[620px]">
                {frame && (
                    <FrameSheetBody
                        key={frame.id}
                        frame={frame}
                        onClose={onClose}
                        onChange={onChange}
                        onPublish={onPublish}
                        onIgnore={onIgnore}
                        onRequeue={onRequeue}
                    />
                )}
            </SheetContent>
        </Sheet>
    )
}

function FrameSheetBody({ frame, onClose, onChange, onPublish, onIgnore, onRequeue }: FrameSheetProps & { frame: FrameData }) {
    const [shownVariant, setShownVariant] = useState<FrameVariant>("x1")

    const missing = missingVariants(frame)
    const mapped = VARIANTS.filter((variant) => !missing.includes(variant))
    const current = mapped.includes(shownVariant) ? shownVariant : mapped[0]
    const previewPage = current ? backgroundPage(frame, current) : frame.pages[0]
    const publishable = canBePublished(frame)

    const set = (change: Partial<FrameData>) => onChange(withRules({ ...frame, ...change }))

    return (
        <>
            <SheetHeader className="gap-3 border-b px-6 py-5">
                <div className="flex items-center gap-3 pr-8">
                    <SheetDescription className="flex-1 text-xs">{EYEBROWS[frame.status]}</SheetDescription>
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
                    value={frame.name}
                    onChange={(event) => set({ name: event.target.value })}
                    className="h-10 text-lg font-medium"
                />
                <span className="text-xs text-muted-foreground">
                    Canva · “{frame.canva.title}” · {frame.width} × {frame.height} px
                </span>
            </SheetHeader>

            <div className="flex flex-col gap-7 px-6 py-6">
                <section className="flex flex-col items-center gap-3 rounded-lg bg-muted/50 p-5">
                    <div className="flex w-full items-center gap-3">
                        {mapped.length > 0 && (
                            <div className="inline-flex rounded-md bg-muted p-0.5">
                                {mapped.map((variant) => (
                                    <button key={variant} type="button" className={segment(variant === current)} onClick={() => setShownVariant(variant)}>
                                        Variant {VARIANT_LABELS[variant]}
                                    </button>
                                ))}
                            </div>
                        )}
                        <span className="ml-auto text-xs text-muted-foreground">
                            {current && previewPage ? `Page ${previewPage.position + 1} of the Canva design` : "No background page: preview of page 1"}
                        </span>
                    </div>
                    <FramePreview frame={frame} page={previewPage} size="lg" />
                </section>

                <section className="flex flex-col gap-3">
                    <div className="flex items-baseline justify-between">
                        <span className={sectionLabel}>Pages of the Canva design</span>
                        <span className="text-xs text-muted-foreground">A background per variant, an overlay if needed</span>
                    </div>
                    <div className="grid grid-cols-[repeat(auto-fill,minmax(150px,1fr))] gap-2.5">
                        {frame.pages.map((page) => (
                            <div
                                key={page.id}
                                className={cn("flex flex-col gap-2 rounded-lg border bg-card p-2.5", rolesOf(frame, page.id) && "border-foreground")}
                            >
                                <div className="flex items-center gap-2.5">
                                    <FramePreview frame={frame} page={page} size="xs" />
                                    <span className="text-sm font-medium">Page {page.position + 1}</span>
                                </div>
                                {LAYERS.map((layer) => (
                                    <div
                                        key={layer}
                                        role="group"
                                        aria-label={`Page ${page.position + 1} ${layer}`}
                                        data-page-layer={`${page.position}-${layer}`}
                                        className="flex items-center gap-2"
                                    >
                                        <span className="w-16 text-xs text-muted-foreground">{LAYER_LABELS[layer]}</span>
                                        <div className="flex flex-1 rounded-md bg-muted p-0.5">
                                            {VARIANTS.map((variant) => {
                                                const pressed = frame.slots[layer][variant] === page.id

                                                return (
                                                    <button
                                                        key={variant}
                                                        type="button"
                                                        aria-pressed={pressed}
                                                        className={segment(pressed)}
                                                        onClick={() => onChange(assignPage(frame, layer, variant, pressed ? null : page.id))}
                                                    >
                                                        {VARIANT_LABELS[variant]}
                                                    </button>
                                                )
                                            })}
                                        </div>
                                    </div>
                                ))}
                            </div>
                        ))}
                    </div>
                    {missing.length > 0 && (
                        <span className={cn("text-xs", missing.length === VARIANTS.length ? "text-destructive" : "text-muted-foreground")}>
                            {missing.length === VARIANTS.length
                                ? "Pick a background page to publish this frame."
                                : `No ${VARIANT_LABELS[missing[0]]} background: clients will only see the ${VARIANT_LABELS[mapped[0]]} variant.`}
                        </span>
                    )}
                </section>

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
                                    onClick={() => set({
                                        categories: active
                                            ? frame.categories.filter((other) => other !== category)
                                            : [...frame.categories, category],
                                    })}
                                    className={cn(
                                        "rounded-full border px-3 py-1 text-xs",
                                        active ? "border-foreground bg-foreground text-background" : "bg-card hover:border-foreground/40",
                                    )}
                                >
                                    {CATEGORY_LABELS[category]}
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
                                    className={segment(frame.orientation === orientation)}
                                    onClick={() => set({ orientation })}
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
                                onClick={() => set({ hidden: !frame.hidden })}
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
                            {publishable ? "" : frame.categories.length === 0 ? "Pick at least one category." : "Map at least one page."}
                        </span>
                        <Button disabled={!publishable} onClick={() => { onPublish(frame); onClose() }}>Publish to library</Button>
                    </>
                )}
                {frame.status === "published" && (
                    <>
                        <Button variant="ghost" onClick={() => { onIgnore(frame, `“${frame.name}” removed from the library`); onClose() }}>
                            Remove from library
                        </Button>
                        <span className="flex-1 text-right text-xs text-muted-foreground">Changes are not saved yet</span>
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
