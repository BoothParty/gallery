import { cn } from "@/lib/utils"

type DropVeilProps = {
    visible: boolean
    title: string
    hint: string
}

/** Darkens the whole window while files are dragged over it. */
export function DropVeil({ visible, title, hint }: DropVeilProps) {
    return (
        <div
            aria-hidden={!visible}
            data-dragging={visible}
            className={cn(
                "pointer-events-none fixed inset-0 z-70 flex items-center justify-center bg-[rgb(20_18_15/0.72)] opacity-0 backdrop-blur-[3px] transition-opacity duration-150",
                visible && "opacity-100",
            )}
        >
            <div className="flex flex-col items-center gap-2 rounded-[10px] border-[1.5px] border-dashed border-white/60 px-15 py-11.5 text-center text-[#fdfcfa]">
                <span className="font-heading text-[34px] leading-tight">{title}</span>
                <span className="text-[13px] text-white/65">{hint}</span>
            </div>
        </div>
    )
}
