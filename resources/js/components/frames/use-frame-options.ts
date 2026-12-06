import { usePage } from "@inertiajs/react"

import type { ColorOption, ThemeOption } from "@/components/frames/types"

/** The colours and themes a frame can take, as the frames screen shares them. */
export function useFrameOptions(): { colors: ColorOption[]; themes: ThemeOption[] } {
    return usePage<{ colors: ColorOption[]; themes: ThemeOption[] }>().props
}
