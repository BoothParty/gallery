import { CATEGORY_LABELS } from "@/components/frames/frame-rules"
import type { FrameCategory } from "@/components/frames/types"
import { Badge } from "@/components/ui/badge"
import { cn } from "@/lib/utils"

/** A rounded toggle, filled while it is on: category filters and toggles. */
export const pill = (active: boolean, className?: string) => cn(
    "rounded-full border px-3 py-1 text-xs",
    className,
    active ? "border-foreground bg-foreground text-background" : "bg-card hover:border-foreground/40",
)

/** One option of a segmented control, raised while it is picked. */
export const segment = (active: boolean, className?: string) => cn(
    className,
    active ? "bg-card shadow-xs" : "text-muted-foreground hover:text-foreground",
)

/** A frame's categories as badges, or a warning badge when it has none. */
export function CategoryBadges({ categories }: { categories: FrameCategory[] }) {
    return categories.length > 0
        ? categories.map((category) => <Badge key={category} variant="neutral">{CATEGORY_LABELS[category]}</Badge>)
        : <Badge variant="warning">No category</Badge>
}
