import { CheckIcon, ChevronDownIcon, MinusIcon } from "lucide-react"

import { FrameColorSwatch } from "@/components/frames/frame-color-swatch"
import { OPTION_KINDS, OPTION_LIST, ORIENTATION_LABELS, plural } from "@/components/frames/frame-rules"
import type { FrameData, FrameOptionKind, FrameOrientation } from "@/components/frames/types"
import { useFrameOptions } from "@/components/frames/use-frame-options"
import { Button } from "@/components/ui/button"
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from "@/components/ui/dropdown-menu"
import { cn } from "@/lib/utils"

type FrameBulkBarProps = {
    /** The selected frames still on screen: every action applies to them only. */
    frames: FrameData[]
    /** Adds a category, a colour or a theme to the frames, or takes it away when every one of them has it. */
    onToggleOption: (kind: FrameOptionKind, id: number, everyFrameHasIt: boolean) => void
    onOrientation: (orientation: FrameOrientation) => void
    onVisibility: (hidden: boolean) => void
    onClear: () => void
}

type Coverage = "all" | "some" | "none"

const MENU_LABELS: Record<FrameOptionKind, string> = { category: "Categories", color: "Colours", theme: "Themes" }

/** The bar's buttons, light on its dark background. */
const onDark = "text-background hover:bg-background/10 hover:text-background"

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

export function FrameBulkBar({ frames, onToggleOption, onOrientation, onVisibility, onClear }: FrameBulkBarProps) {
    const options = useFrameOptions()

    if (frames.length === 0) {
        return null
    }

    return (
        <div
            data-bulk-bar
            className="sticky top-3 z-10 flex flex-wrap items-center gap-2 rounded-lg bg-foreground py-2 pr-3 pl-4 text-sm text-background shadow-lg"
        >
            <span className="mr-2 tabular-nums">{plural(frames.length, "frame")} selected</span>

            {OPTION_KINDS.map((kind) => (
                <DropdownMenu key={kind}>
                    <DropdownMenuTrigger asChild>
                        <Button size="sm" variant="outline" className={cn("border-background/25 bg-transparent", onDark)}>
                            {MENU_LABELS[kind]} <ChevronDownIcon />
                        </Button>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent align="start">
                        {options[OPTION_LIST[kind]].map((option) => {
                            const state = coverage(frames, (frame) => frame[OPTION_LIST[kind]].includes(option.id))

                            return (
                                <DropdownMenuItem
                                    key={option.id}
                                    onSelect={(event) => {
                                        // The menu stays open to pick several values.
                                        event.preventDefault()
                                        onToggleOption(kind, option.id, state === "all")
                                    }}
                                >
                                    <Mark state={state} />
                                    {"hex" in option && <FrameColorSwatch decorative hex={option.hex} label={option.label} className="size-3.5" />}
                                    {option.label}
                                </DropdownMenuItem>
                            )
                        })}
                    </DropdownMenuContent>
                </DropdownMenu>
            ))}

            <DropdownMenu>
                <DropdownMenuTrigger asChild>
                    <Button size="sm" variant="outline" className={cn("border-background/25 bg-transparent", onDark)}>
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

            <Button size="sm" variant="ghost" className={onDark} onClick={() => onVisibility(false)}>
                Show to clients
            </Button>
            <Button size="sm" variant="ghost" className={onDark} onClick={() => onVisibility(true)}>
                Hide from clients
            </Button>
            <Button size="sm" variant="ghost" className={cn(onDark, "ml-auto text-background/70")} onClick={onClear}>
                Clear
            </Button>
        </div>
    )
}
