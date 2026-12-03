import { ChevronDownIcon, Settings2Icon } from "lucide-react"

import { FrameColorSwatch } from "@/components/frames/frame-color-swatch"
import { Button } from "@/components/ui/button"
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuRadioGroup, DropdownMenuRadioItem, DropdownMenuSeparator, DropdownMenuTrigger } from "@/components/ui/dropdown-menu"

type FrameFilterOption = { id: number, label: string, hex?: string }

type FrameFilterMenuProps = {
    /** Tags the button and its options, for tests: `data-filter`, `data-<name>-filter` (the option's id) and `data-option-label`; `data-manage` tags "Manage…". */
    name: "category" | "color" | "theme"
    /** What the filter is, shown on the button while nothing is picked. */
    label: string
    /** The option that removes the filter. */
    allLabel: string
    /** The id of the picked option, or "all". */
    value: number | "all"
    options: FrameFilterOption[]
    onChange: (value: number | "all") => void
    /** Opens the window editing the options; when given, "Manage…" ends the menu. */
    onManage?: () => void
}

/** A filter as a drop-down: its button shows the picked option, highlighted, so an active filter is never hidden. */
export function FrameFilterMenu({ name, label, allLabel, value, options, onChange, onManage }: FrameFilterMenuProps) {
    const picked = options.find((option) => option.id === value)
    const optionAttributes = (id: number | "all", optionLabel: string) => ({ [`data-${name}-filter`]: id, "data-option-label": optionLabel })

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
                {/* Radio values are strings: "all" or an id. */}
                <DropdownMenuRadioGroup
                    value={String(value)}
                    onValueChange={(next) => onChange(next === "all" ? "all" : Number(next))}
                >
                    {([{ id: "all", label: allLabel }, ...options] as (Omit<FrameFilterOption, "id"> & { id: number | "all" })[]).map((option) => (
                        <DropdownMenuRadioItem
                            key={option.id}
                            value={String(option.id)}
                            className="data-[state=checked]:font-semibold"
                            {...optionAttributes(option.id, option.label)}
                        >
                            {option.hex && <FrameColorSwatch decorative hex={option.hex} label={option.label} className="size-3.5" />}
                            {option.label}
                        </DropdownMenuRadioItem>
                    ))}
                </DropdownMenuRadioGroup>
                {onManage && (
                    <>
                        <DropdownMenuSeparator />
                        <DropdownMenuItem data-manage={name} onSelect={onManage}>
                            <Settings2Icon />
                            Manage…
                        </DropdownMenuItem>
                    </>
                )}
            </DropdownMenuContent>
        </DropdownMenu>
    )
}
