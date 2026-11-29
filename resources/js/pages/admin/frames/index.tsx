import { AdminLayout, type SidebarData } from "@/components/admin-layout"
import type { FrameData } from "@/components/frames/types"

type PageProps = SidebarData & { frames: FrameData[] }

export default function FramesIndex({ frames, ...sidebar }: PageProps) {
    return (
        <AdminLayout
            title="Administration / Frames"
            sidebar={sidebar}
            description="Frames designed in Canva, offered to clients to get ideas and pick theirs."
        >
            <p className="text-sm text-muted-foreground">{frames.length} frames</p>
        </AdminLayout>
    )
}
