import { usePage } from "@inertiajs/react"

import type { FrameOptions } from "@/components/frames/types"

/** The categories, colours and themes a frame can take, as the frames screen shares them. */
export function useFrameOptions(): FrameOptions {
    return usePage<{ options: FrameOptions }>().props.options
}
