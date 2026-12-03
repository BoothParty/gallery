import { cn } from "@/lib/utils"

type FrameColorSwatchProps = React.ComponentProps<"span"> & {
    hex: string
    label: string
    /** Ringed while it is the picked colour. */
    active?: boolean
    /** Hidden from assistive tech, for when the parent already names the colour. */
    decorative?: boolean
}

/** A round dab of a frame colour, named for assistive tech unless decorative. */
export function FrameColorSwatch({ hex, label, active = false, decorative = false, className, ...props }: FrameColorSwatchProps) {
    return (
        <span
            {...props}
            {...(decorative ? { "aria-hidden": true } : { role: "img", "aria-label": label, title: label })}
            style={{ backgroundColor: hex }}
            className={cn(
                "inline-block size-4 shrink-0 rounded-full border border-foreground/15",
                active && "ring-2 ring-foreground ring-offset-2 ring-offset-background",
                className,
            )}
        />
    )
}

type FrameColorButtonProps = Omit<React.ComponentProps<"button">, "color"> & {
    hex: string
    label: string
    active: boolean
    /** Size of the swatch inside. */
    swatchClassName?: string
}

/** A frame colour to pick or filter by: the swatch as a toggle button, named once. */
export function FrameColorButton({ hex, label, active, swatchClassName, className, ...props }: FrameColorButtonProps) {
    return (
        <button
            type="button"
            aria-pressed={active}
            aria-label={label}
            title={label}
            {...props}
            className={cn("rounded-full p-0.5 focus-visible:outline-2 focus-visible:outline-ring", className)}
        >
            <FrameColorSwatch decorative hex={hex} label={label} active={active} className={swatchClassName} />
        </button>
    )
}
