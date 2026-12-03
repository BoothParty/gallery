import { cn } from "@/lib/utils"

type FrameColorSwatchProps = React.ComponentProps<"span"> & {
    hex: string
    label: string
    /** Ringed while it is the picked colour. */
    active?: boolean
}

/** A round dab of a frame colour, named for assistive tech. */
export function FrameColorSwatch({ hex, label, active = false, className, ...props }: FrameColorSwatchProps) {
    return (
        <span
            {...props}
            role="img"
            aria-label={label}
            title={label}
            style={{ backgroundColor: hex }}
            className={cn(
                "inline-block size-4 shrink-0 rounded-full border border-foreground/15",
                active && "ring-2 ring-foreground ring-offset-2 ring-offset-background",
                className,
            )}
        />
    )
}
