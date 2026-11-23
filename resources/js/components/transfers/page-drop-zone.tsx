import { useRef, useState } from "react"
import { FolderUpIcon } from "lucide-react"

import { DropVeil } from "@/components/drop-veil"
import { useWindowFileDrop } from "@/hooks/use-window-file-drop"
import { collectFromDataTransfer, collectFromInput, type CollectedFolder } from "@/lib/folder-drop"
import { cn } from "@/lib/utils"

type PageDropZoneProps = {
    /** Off while the dialog is open, its own drop zone taking the folder then, or while an upload runs. */
    enabled: boolean
    onPick: (collected: CollectedFolder) => void
}

/**
 * The zone under the heading, and a veil over the whole window while files
 * are dragged over it: a folder dropped anywhere opens the new transfer.
 */
export function PageDropZone({ enabled, onPick }: PageDropZoneProps) {
    const [error, setError] = useState<string | null>(null)
    const inputRef = useRef<HTMLInputElement>(null)
    const dragging = useWindowFileDrop(enabled, (dataTransfer) => {
        setError(null)
        collectFromDataTransfer(dataTransfer).then(onPick, (reason: Error) => setError(reason.message))
    })

    return (
        <>
            <button
                type="button"
                disabled={!enabled}
                onClick={() => inputRef.current?.click()}
                className={cn(
                    "flex w-full items-center gap-4 rounded-lg border-[1.5px] border-dashed border-foreground/20 px-5 py-4.5 text-left transition-colors enabled:hover:border-foreground/45 enabled:hover:bg-card disabled:cursor-not-allowed disabled:opacity-50",
                    dragging && "border-foreground bg-card",
                )}
            >
                <span className="flex size-11 shrink-0 items-center justify-center rounded-full bg-muted">
                    <FolderUpIcon className="size-4.5" />
                </span>
                <span className="flex min-w-0 flex-1 flex-col gap-0.75">
                    <span className="font-heading text-[19px] leading-tight">Drop the photobooth folder here</span>
                    <span className="text-[13px] text-pretty text-muted-foreground">
                        The new transfer opens with it, ready to be named. You can also{" "}
                        <span className="text-foreground underline underline-offset-3">choose a folder</span>.
                    </span>
                    {error && <span className="text-[13px] text-destructive">{error}</span>}
                </span>
            </button>
            <input
                ref={inputRef}
                id="transfer-page-folder"
                type="file"
                multiple
                className="sr-only"
                tabIndex={-1}
                {...{ webkitdirectory: "" }}
                onChange={(event) => {
                    if (event.target.files?.length) {
                        onPick(collectFromInput(event.target.files))
                    }
                    event.target.value = ""
                }}
            />

            <DropVeil visible={dragging} title="Drop to create a transfer" hint="Name it, and the upload starts" />
        </>
    )
}
