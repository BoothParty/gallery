import { ChevronDownIcon } from "lucide-react"

import { FrameColorSwatch } from "@/components/frames/frame-color-swatch"
import { Button } from "@/components/ui/button"
import { DropdownMenu, DropdownMenuContent, DropdownMenuRadioGroup, DropdownMenuRadioItem, DropdownMenuTrigger } from "@/components/ui/dropdown-menu"

type FrameFilterOption<T extends string> = { value: T, label: string, hex?: string }

type FrameFilterMenuProps<T extends string> = {
    /** Tags the button and its options, for tests: `data-filter`, `data-<name>-filter`. */
    name: "category" | "color" | "theme"
    /** What the filter is, shown on the button while nothing is picked. */
    label: string
    /** The option that removes the filter. */
    allLabel: string
    value: T | "all"
    options: FrameFilterOption<T>[]
    onChange: (value: T | "all") => void
}

/** A filter as a drop-down: its button shows the picked option, highlighted, so an active filter is never hidden. */
export function FrameFilterMenu<T extends string>({ name, label, allLabel, value, options, onChange }: FrameFilterMenuProps<T>) {
    const picked = options.find((option) => option.value === value)
    const optionAttribute = (optionValue: string) => ({ [`data-${name}-filter`]: optionValue })

    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <Button
                    type="button"
                    variant={picked ? "default" : "outline"}
                    data-filter={name}
                    className="h-10 gap-1.5"
                >
                    {picked?.hex && <FrameColorSwatch decorative hex={picked.hex} label={picked.label} className="size-3.5" />}
                    {picked?.label ?? label}
                    <ChevronDownIcon />
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="start" className="min-w-48">
                <DropdownMenuRadioGroup value={value} onValueChange={(next) => onChange(next as T | "all")}>
                    {([{ value: "all", label: allLabel }, ...options] as FrameFilterOption<T | "all">[]).map((option) => (
                        <DropdownMenuRadioItem
                            key={option.value}
                            value={option.value}
                            className="data-[state=checked]:font-semibold"
                            {...optionAttribute(option.value)}
                        >
                            {option.hex && <FrameColorSwatch decorative hex={option.hex} label={option.label} className="size-3.5" />}
                            {option.label}
                        </DropdownMenuRadioItem>
                    ))}
                </DropdownMenuRadioGroup>
            </DropdownMenuContent>
        </DropdownMenu>
    )
}
