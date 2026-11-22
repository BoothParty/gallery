import { useEffect, useRef, useState } from "react"

const carriesFiles = (event: DragEvent) => Array.from(event.dataTransfer?.types ?? []).includes("Files")

/**
 * Listens for files dragged anywhere over the window and hands over what is
 * dropped. Answers whether files are being dragged right now, for the veil.
 */
export function useWindowFileDrop(enabled: boolean, onDrop: (dataTransfer: DataTransfer) => void): boolean {
    const [dragging, setDragging] = useState(false)
    // Read through a ref so the window listeners need not be swapped on every render.
    const onDropRef = useRef(onDrop)

    useEffect(() => {
        onDropRef.current = onDrop
    })

    useEffect(() => {
        if (!enabled) {
            return
        }

        // dragenter and dragleave fire for every child crossed: only the
        // outermost pair means the files entered or left the window.
        let depth = 0

        const enter = (event: DragEvent) => {
            if (carriesFiles(event)) {
                event.preventDefault()
                depth++
                setDragging(true)
            }
        }
        const over = (event: DragEvent) => carriesFiles(event) && event.preventDefault()
        const leave = (event: DragEvent) => {
            if (carriesFiles(event) && --depth <= 0) {
                depth = 0
                setDragging(false)
            }
        }
        const drop = (event: DragEvent) => {
            if (!carriesFiles(event) || !event.dataTransfer) {
                return
            }

            event.preventDefault()
            depth = 0
            setDragging(false)
            onDropRef.current(event.dataTransfer)
        }

        window.addEventListener("dragenter", enter)
        window.addEventListener("dragover", over)
        window.addEventListener("dragleave", leave)
        window.addEventListener("drop", drop)

        return () => {
            window.removeEventListener("dragenter", enter)
            window.removeEventListener("dragover", over)
            window.removeEventListener("dragleave", leave)
            window.removeEventListener("drop", drop)
            setDragging(false)
        }
    }, [enabled])

    return dragging
}
