import { useEffect, useMemo, useState } from "react"
import { router, usePage, usePoll } from "@inertiajs/react"
import { toast } from "sonner"
import { InboxIcon } from "lucide-react"

import { AdminLayout, type SidebarData } from "@/components/admin-layout"
import { CanvaSyncButton } from "@/components/frames/canva-sync-button"
import { FrameBulkBar } from "@/components/frames/frame-bulk-bar"
import { FrameCard } from "@/components/frames/frame-card"
import { FrameIgnoredRow, FrameReviewRow } from "@/components/frames/frame-review-row"
import { FrameSheet } from "@/components/frames/frame-sheet"
import { CATEGORIES, CATEGORY_LABELS, ORIENTATION_LABELS, applyAssignments, matchesSearch, plural, withRules } from "@/components/frames/frame-rules"
import type { CanvaState, FrameCategory, FrameChange, FrameData, FrameOrientation } from "@/components/frames/types"
import { Button } from "@/components/ui/button"
import { Checkbox } from "@/components/ui/checkbox"
import { Input } from "@/components/ui/input"
import { Toaster } from "@/components/ui/sonner"
import { Tabs, TabsContent, TabsList, TabsTrigger } from "@/components/ui/tabs"
import { cn } from "@/lib/utils"

type PageProps = SidebarData & { frames: FrameData[], canva: CanvaState }

type Tab = "library" | "review" | "ignored"

type Payload = NonNullable<Parameters<typeof router.post>[1]>

const pill = (active: boolean) => cn(
    "inline-flex items-center gap-1.5 rounded-full border px-3 py-1 text-xs transition-colors",
    active ? "border-foreground bg-foreground text-background" : "bg-card hover:border-foreground/40",
)

/**
 * Frames designed in Canva. Every change is saved as it is made: the screen
 * shows it at once, and puts the frames back if the server turns it down.
 */
export default function FramesIndex({ frames, canva, ...sidebar }: PageProps) {
    const { flash } = usePage<PageProps>()
    const canvaError = (flash as { canva_error?: string }).canva_error

    useEffect(() => {
        if (canvaError) {
            toast.error(canvaError)
        }
    }, [canvaError])

    const startSync = () => router.post(route("admin.frames.sync"), {}, {
        preserveScroll: true,
        onSuccess: () => toast("Sync started"),
    })

    // While a sync runs, then while its pages download (bounded, so a failed export does not poll forever).
    const awaitingImages = canva.last_synced_at !== null
        && Date.now() - new Date(canva.last_synced_at).getTime() < 10 * 60 * 1000
        // A frame just imported has no page at all until its export succeeds.
        && frames.some((frame) => frame.status !== "ignored"
            && (frame.pages.length === 0 || frame.pages.some((page) => page.image_url === null)))
    const polling = canva.syncing || awaitingImages
    const { start, stop } = usePoll(5000, { only: ["frames", "canva"] }, { autoStart: false })

    useEffect(() => {
        if (polling) {
            start()
        } else {
            stop()
        }

        return stop
    }, [polling, start, stop])

    const [saving, setSaving] = useState(0)
    const [tab, setTab] = useState<Tab>("library")
    const [search, setSearch] = useState("")
    const [category, setCategory] = useState<FrameCategory | "all">("all")
    const [orientation, setOrientation] = useState<FrameOrientation | "all">("all")
    const [openId, setOpenId] = useState<string | null>(null)
    const [selection, setSelection] = useState<Set<string>>(new Set())

    const library = frames.filter((frame) => frame.status === "published")
    const review = frames.filter((frame) => frame.status === "pending")
    const ignored = frames.filter((frame) => frame.status === "ignored")

    const shown = useMemo(() => library.filter((frame) =>
        (category === "all" || frame.categories.includes(category))
        && (orientation === "all" || frame.orientation === orientation)
        && matchesSearch(frame, search),
    ), [library, category, orientation, search])

    /** Sends a change, showing it on the frames it touches until the server answers. */
    const send = (
        method: "post" | "patch",
        url: string,
        data: Payload,
        ids: string[],
        change: (frame: FrameData) => FrameData,
        success?: string,
    ) => {
        setSaving((count) => count + 1)
        router
            .optimistic<PageProps>((props) => ({
                frames: props.frames.map((frame) => ids.includes(frame.id) ? withRules(change(frame)) : frame),
            }))[method](url, data, {
                preserveScroll: true,
                only: ["frames"],
                onSuccess: () => success && toast(success),
                onError: (errors) => toast.error(Object.values(errors)[0] ?? "This change could not be saved."),
                onHttpException: () => {
                    toast.error("This change could not be saved.")

                    return false
                },
                onFinish: () => setSaving((count) => count - 1),
            })
    }

    const save = (frame: FrameData, change: FrameChange) => {
        const { add_category: added, remove_category: removed, assignments = [], ...fields } = change

        send("patch", route("admin.frames.update", frame.id), change, [frame.id], (current) => ({
            ...applyAssignments(current, assignments),
            ...fields,
            categories: added && !current.categories.includes(added)
                ? [...current.categories, added]
                : current.categories.filter((category) => category !== removed),
        }))
    }

    const publish = (frame: FrameData) => send(
        "post", route("admin.frames.publish", frame.id), {}, [frame.id],
        (current) => ({ ...current, status: "published", published_at: current.published_at ?? new Date().toISOString() }),
        `“${frame.name}” added to the library`,
    )

    const ignore = (frame: FrameData, message = `“${frame.name}” ignored`) => send(
        "post", route("admin.frames.ignore", frame.id), {}, [frame.id],
        (current) => ({ ...current, status: "ignored" }),
        message,
    )

    const requeue = (frame: FrameData) => send(
        "post", route("admin.frames.requeue", frame.id), {}, [frame.id],
        (current) => ({ ...current, status: "pending" }),
        `“${frame.name}” back to review`,
    )

    // Only the selected frames the filters still show: a selection made before filtering never reaches hidden cards.
    const selected = shown.filter((frame) => selection.has(frame.id))
    const allShownSelected = shown.length > 0 && shown.every((frame) => selection.has(frame.id))

    const toggleSelection = (id: string) => setSelection((current) => {
        const next = new Set(current)

        if (!next.delete(id)) {
            next.add(id)
        }

        return next
    })

    const updateSelected = (data: Payload, change: (frame: FrameData) => FrameData, success?: string) => {
        const ids = selected.map((frame) => frame.id)

        send("patch", route("admin.frames.bulk-update"), { frames: ids, ...data }, ids, change, success)
    }

    const setSelectedVisibility = (hidden: boolean) => updateSelected(
        { hidden },
        (frame) => ({ ...frame, hidden }),
        hidden ? `${plural(selected.length, "frame")} hidden from clients` : `${plural(selected.length, "frame")} visible in the catalogue`,
    )

    const changeTab = (value: Tab) => {
        setTab(value)
        setSelection(new Set())
    }

    const counts: Record<Tab, number> = { library: library.length, review: review.length, ignored: ignored.length }

    return (
        <AdminLayout
            title="Administration / Frames"
            sidebar={sidebar}
            description="Frames designed in Canva, offered to clients to get ideas and pick theirs."
            actions={<CanvaSyncButton canva={canva} onSync={startSync} />}
        >
            <Tabs value={tab} onValueChange={(value) => changeTab(value as Tab)}>
                <TabsList variant="line" className="mb-2">
                    {([["library", "Library"], ["review", "To review"], ["ignored", "Ignored"]] as const).map(([value, label]) => (
                        <TabsTrigger key={value} value={value}>
                            {label}
                            <span
                                data-tab-count={value}
                                className={cn(
                                    "rounded-full px-1.5 text-[11px] tabular-nums",
                                    value === "review" && counts.review > 0 ? "bg-foreground text-background" : "bg-foreground/7",
                                )}
                            >
                                {counts[value]}
                            </span>
                        </TabsTrigger>
                    ))}
                </TabsList>

                <TabsContent value="library" className="flex flex-col gap-4">
                    {review.length > 0 && (
                        <div className="flex flex-wrap items-center gap-3 rounded-lg border bg-card px-4 py-3">
                            <InboxIcon className="size-4 text-muted-foreground" />
                            <span className="flex min-w-0 flex-1 flex-col">
                                <span className="text-sm font-medium">
                                    {review.length} new Canva design{review.length > 1 ? "s" : ""} to review
                                </span>
                                <span className="text-xs text-muted-foreground">
                                    Pick their background and overlay pages and add a category before publishing them.
                                </span>
                            </span>
                            <Button size="sm" onClick={() => changeTab("review")}>Review</Button>
                        </div>
                    )}

                    <div className="flex flex-wrap items-center gap-3">
                        <Input
                            value={search}
                            onChange={(event) => setSearch(event.target.value)}
                            aria-label="Search frames"
                            placeholder="Search frames…"
                            className="max-w-xs"
                        />
                        <div className="inline-flex h-10 rounded-lg bg-muted p-1">
                            {([["all", "All formats"], ["portrait", ORIENTATION_LABELS.portrait], ["landscape", ORIENTATION_LABELS.landscape]] as const).map(([value, label]) => (
                                <button
                                    key={value}
                                    type="button"
                                    data-orientation-filter={value}
                                    aria-pressed={orientation === value}
                                    onClick={() => setOrientation(value)}
                                    className={cn(
                                        "rounded-md px-3.5 text-sm",
                                        orientation === value ? "bg-card shadow-xs" : "text-muted-foreground hover:text-foreground",
                                    )}
                                >
                                    {label}
                                </button>
                            ))}
                        </div>
                        <Button
                            variant="ghost"
                            size="sm"
                            className="ml-auto"
                            disabled={shown.length === 0}
                            onClick={() => setSelection((current) => {
                                const next = new Set(current)
                                shown.forEach((frame) => allShownSelected ? next.delete(frame.id) : next.add(frame.id))

                                return next
                            })}
                        >
                            {allShownSelected ? "Deselect all" : "Select all"}
                        </Button>
                        <span className="text-xs text-muted-foreground tabular-nums">{plural(shown.length, "frame")}</span>
                    </div>

                    <div className="flex flex-wrap gap-1.5">
                        {(["all", ...CATEGORIES] as const).map((value) => (
                            <button
                                key={value}
                                type="button"
                                data-category-filter={value}
                                aria-pressed={category === value}
                                onClick={() => setCategory(value)}
                                className={pill(category === value)}
                            >
                                {value === "all" ? "All" : CATEGORY_LABELS[value]}
                                <span className="tabular-nums opacity-60">
                                    {value === "all" ? library.length : library.filter((frame) => frame.categories.includes(value)).length}
                                </span>
                            </button>
                        ))}
                    </div>

                    <FrameBulkBar
                        frames={selected}
                        onToggleCategory={(category, everyFrameHasIt) => updateSelected(
                            everyFrameHasIt ? { remove_category: category } : { add_category: category },
                            (frame) => ({
                                ...frame,
                                categories: everyFrameHasIt
                                    ? frame.categories.filter((other) => other !== category)
                                    : frame.categories.includes(category) ? frame.categories : [...frame.categories, category],
                            }),
                        )}
                        onOrientation={(value) => updateSelected({ orientation: value }, (frame) => ({ ...frame, orientation: value }))}
                        onVisibility={setSelectedVisibility}
                        onClear={() => setSelection(new Set())}
                    />

                    {shown.length > 0 ? (
                        <div className="grid grid-cols-[repeat(auto-fill,minmax(200px,1fr))] gap-3">
                            {shown.map((frame) => (
                                <FrameCard
                                    key={frame.id}
                                    frame={frame}
                                    onOpen={() => setOpenId(frame.id)}
                                    selected={selection.has(frame.id)}
                                    corner={
                                        <Checkbox
                                            aria-label={`Select ${frame.name}`}
                                            checked={selection.has(frame.id)}
                                            onCheckedChange={() => toggleSelection(frame.id)}
                                            className="size-5 bg-card shadow-xs"
                                        />
                                    }
                                />
                            ))}
                        </div>
                    ) : (
                        <p className="rounded-lg border border-dashed px-4 py-12 text-center text-sm text-muted-foreground">
                            {library.length === 0 ? "No frame in the library yet." : "No frame matches these filters."}
                        </p>
                    )}
                </TabsContent>

                <TabsContent value="review" className="flex flex-col gap-3">
                    {review.map((frame) => (
                        <FrameReviewRow
                            key={frame.id}
                            frame={frame}
                            onIgnore={() => ignore(frame)}
                            onReview={() => setOpenId(frame.id)}
                            onPublish={() => publish(frame)}
                        />
                    ))}
                    {review.length === 0 && (
                        <p className="rounded-lg border border-dashed px-4 py-12 text-center text-sm text-muted-foreground">
                            All caught up. New designs from the Canva folder will show up here.
                        </p>
                    )}
                </TabsContent>

                <TabsContent value="ignored" className="flex flex-col gap-2">
                    {ignored.map((frame) => <FrameIgnoredRow key={frame.id} frame={frame} onRequeue={() => requeue(frame)} />)}
                    {ignored.length === 0 && (
                        <p className="rounded-lg border border-dashed px-4 py-12 text-center text-sm text-muted-foreground">
                            No ignored design.
                        </p>
                    )}
                </TabsContent>
            </Tabs>

            <FrameSheet
                frame={frames.find((frame) => frame.id === openId) ?? null}
                onClose={() => setOpenId(null)}
                onChange={(change) => openId && save(frames.find((frame) => frame.id === openId)!, change)}
                saving={saving > 0}
                onPublish={publish}
                onIgnore={ignore}
                onRequeue={requeue}
            />

            <Toaster position="bottom-center" />
        </AdminLayout>
    )
}
