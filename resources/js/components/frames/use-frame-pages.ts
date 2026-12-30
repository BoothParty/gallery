import { useEffect, useState } from "react"

import type { FrameData, FramePageData } from "@/components/frames/types"

/**
 * Every page of a frame, which the list leaves out. Loaded again each time the server sends the frame anew (a saved
 * change, a sync), so the pages follow Canva while the sheet is open.
 */
export function useFramePages(frame: FrameData): { pages: FramePageData[]; status: "loading" | "failed" | "ready" } {
    const [loaded, setLoaded] = useState<FramePageData[] | null>(null)
    const [failed, setFailed] = useState(false)

    useEffect(() => {
        const controller = new AbortController()

        fetch(route("admin.frames.pages", frame.id), { headers: { Accept: "application/json" }, signal: controller.signal })
            .then((response) => response.ok ? response.json() : Promise.reject(new Error(`HTTP ${response.status}`)))
            .then((pages: FramePageData[]) => {
                setLoaded(pages)
                setFailed(false)
            })
            .catch(() => !controller.signal.aborted && setFailed(true))

        return () => controller.abort()
    }, [frame])

    if (loaded === null) {
        const complete = frame.pages.length === frame.pages_count

        return { pages: frame.pages, status: complete ? "ready" : failed ? "failed" : "loading" }
    }

    // The list's version is the fresher one until the pages are loaded again.
    return { pages: loaded.map((page) => frame.pages.find((listed) => listed.id === page.id) ?? page), status: "ready" }
}
