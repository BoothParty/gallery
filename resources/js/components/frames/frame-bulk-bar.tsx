import { CheckIcon, ChevronDownIcon, MinusIcon } from "lucide-react"

import { CATEGORIES, CATEGORY_LABELS, ORIENTATION_LABELS, plural } from "@/components/frames/frame-rules"
import type { FrameCategory, FrameData, FrameOrientation } from "@/components/frames/types"
import { Button } from "@/components/ui/button"
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from "@/components/ui/dropdown-menu"

type FrameBulkBarProps = {
    /** The selected frames still on screen: every action applies to them only. */
    frames: FrameData[]
    onToggleCategory: (category: FrameCategory, everyFrameHasIt: boolean) => void
    onOrientation: (orientation: FrameOrientation) => void
    onVisibility: (hidden: boolean) => void
    onClear: () => void
}

type Coverage = "all" | "some" | "none"

function coverage(frames: FrameData[], has: (frame: FrameData) => boolean): Coverage {
    const count = frames.filter(has).length

    return count === 0 ? "none" : count === frames.length ? "all" : "some"
}

function Mark({ state }: { state: Coverage }) {
    return (
        <span className="flex size-4 items-center justify-center rounded-[4px] border border-input data-[state=all]:border-primary data-[state=all]:bg-primary data-[state=all]:text-primary-foreground" data-state={state}>
            {state === "all" && <CheckIcon className="size-3" />}
            {state === "some" && <MinusIcon className="size-3" />}
        </span>
    )
}

export function FrameBulkBar({ frames, onToggleCategory, onOrientation, onVisibility, onClear }: FrameBulkBarProps) {
    if (frames.length === 0) {
        return null
    }

    return (
        <div
            data-bulk-bar
            className="sticky top-3 z-10 flex flex-wrap items-center gap-2 rounded-lg bg-foreground py-2 pr-3 pl-4 text-sm text-background shadow-lg"
        >
            <span className="mr-2 tabular-nums">{plural(frames.length, "frame")} selected</span>

            <DropdownMenu>
                <DropdownMenuTrigger asChild>
                    <Button size="sm" variant="outline" className="border-background/25 bg-transparent text-background hover:bg-background/10 hover:text-background">
                        Categories <ChevronDownIcon />
                    </Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="start">
                    {CATEGORIES.map((category) => {
                        const state = coverage(frames, (frame) => frame.categories.includes(category))

                        return (
                            <DropdownMenuItem
                                key={category}
                                onSelect={(event) => {
                                    event.preventDefault()
                                    onToggleCategory(category, state === "all")
                                }}
                            >
                                <Mark state={state} />
                                {CATEGORY_LABELS[category]}
                            </DropdownMenuItem>
                        )
                    })}
                </DropdownMenuContent>
            </DropdownMenu>

            <DropdownMenu>
                <DropdownMenuTrigger asChild>
                    <Button size="sm" variant="outline" className="border-background/25 bg-transparent text-background hover:bg-background/10 hover:text-background">
                        Format <ChevronDownIcon />
                    </Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="start">
                    {(["portrait", "landscape"] as const).map((orientation) => (
                        <DropdownMenuItem key={orientation} onSelect={() => onOrientation(orientation)}>
                            <Mark state={coverage(frames, (frame) => frame.orientation === orientation)} />
                            {ORIENTATION_LABELS[orientation]}
                        </DropdownMenuItem>
                    ))}
                </DropdownMenuContent>
            </DropdownMenu>

            <Button size="sm" variant="ghost" className="text-background hover:bg-background/10 hover:text-background" onClick={() => onVisibility(false)}>
                Show to clients
            </Button>
            <Button size="sm" variant="ghost" className="text-background hover:bg-background/10 hover:text-background" onClick={() => onVisibility(true)}>
                Hide from clients
            </Button>
            <Button size="sm" variant="ghost" className="ml-auto text-background/70 hover:bg-background/10 hover:text-background" onClick={onClear}>
                Clear
            </Button>
        </div>
    )
}
