import { usePage } from "@inertiajs/react"
import { CheckIcon, ChevronDownIcon, MinusIcon } from "lucide-react"

import { FrameColorSwatch } from "@/components/frames/frame-color-swatch"
import { CATEGORIES, CATEGORY_LABELS, ORIENTATION_LABELS, plural } from "@/components/frames/frame-rules"
import type { ColorOption, FrameCategory, FrameData, FrameOrientation, ThemeOption } from "@/components/frames/types"
import { Button } from "@/components/ui/button"
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from "@/components/ui/dropdown-menu"
import { cn } from "@/lib/utils"

type FrameBulkBarProps = {
    /** The selected frames still on screen: every action applies to them only. */
    frames: FrameData[]
    onToggleCategory: (category: FrameCategory, everyFrameHasIt: boolean) => void
    onOrientation: (orientation: FrameOrientation) => void
    onColor: (color: string) => void
    onTheme: (theme: string) => void
    onVisibility: (hidden: boolean) => void
    onClear: () => void
}

type Coverage = "all" | "some" | "none"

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

export function FrameBulkBar({ frames, onToggleCategory, onOrientation, onColor, onTheme, onVisibility, onClear }: FrameBulkBarProps) {
    const { colors, themes } = usePage<{ colors: ColorOption[]; themes: ThemeOption[] }>().props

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
                    <Button size="sm" variant="outline" className={cn("border-background/25 bg-transparent", onDark)}>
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
                    <Button size="sm" variant="outline" className={cn("border-background/25 bg-transparent", onDark)}>
                        Colour <ChevronDownIcon />
                    </Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="start">
                    {colors.map((color) => (
                        <DropdownMenuItem key={color.value} onSelect={() => onColor(color.value)}>
                            <Mark state={coverage(frames, (frame) => frame.color === color.value)} />
                            <FrameColorSwatch hex={color.hex} label={color.label} className="size-3.5" />
                            {color.label}
                        </DropdownMenuItem>
                    ))}
                </DropdownMenuContent>
            </DropdownMenu>

            <DropdownMenu>
                <DropdownMenuTrigger asChild>
                    <Button size="sm" variant="outline" className={cn("border-background/25 bg-transparent", onDark)}>
                        Theme <ChevronDownIcon />
                    </Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="start">
                    {themes.map((theme) => (
                        <DropdownMenuItem key={theme.value} onSelect={() => onTheme(theme.value)}>
                            <Mark state={coverage(frames, (frame) => frame.theme === theme.value)} />
                            {theme.label}
                        </DropdownMenuItem>
                    ))}
                </DropdownMenuContent>
            </DropdownMenu>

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
