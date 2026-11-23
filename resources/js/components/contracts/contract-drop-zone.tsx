import { useRef, useState } from "react"
import { FileUpIcon, LoaderCircleIcon } from "lucide-react"

import { DropVeil } from "@/components/drop-veil"
import { useWindowFileDrop } from "@/hooks/use-window-file-drop"
import { cn } from "@/lib/utils"

type ContractDropZoneProps = {
    /** Off while the review dialog is open. */
    enabled: boolean
    /** The file going out to Documenso, if any: the zone is off meanwhile. */
    uploading: string | null
    error: string | null
    onPick: (pdf: File) => void
}

const isPdf = (file: File) => file.type === "application/pdf" || file.name.toLowerCase().endsWith(".pdf")

/**
 * The zone under the heading, and a veil over the whole window while a file
 * is dragged over it: a PDF dropped anywhere goes to Documenso as a draft.
 */
export function ContractDropZone({ enabled: allowed, uploading, error, onPick }: ContractDropZoneProps) {
    const [dropError, setDropError] = useState<string | null>(null)
    const inputRef = useRef<HTMLInputElement>(null)
    const enabled = allowed && uploading === null

    const pick = (files: FileList) => {
        if (files.length !== 1 || !isPdf(files[0])) {
            setDropError(files.length > 1 ? "Drop one contract at a time." : "The contract must be a PDF.")

            return
        }

        setDropError(null)
        onPick(files[0])
    }

    const dragging = useWindowFileDrop(enabled, (dataTransfer) => pick(dataTransfer.files))
    const message = dropError ?? error

    return (
        <>
            <button
                type="button"
                data-contract-drop-zone
                disabled={!enabled}
                onClick={() => inputRef.current?.click()}
                className={cn(
                    "flex w-full items-center gap-4 rounded-lg border-[1.5px] border-dashed border-foreground/20 px-5 py-4.5 text-left transition-colors enabled:hover:border-foreground/45 enabled:hover:bg-card disabled:cursor-not-allowed",
                    dragging && "border-foreground bg-card",
                )}
            >
                <span className="flex size-11 shrink-0 items-center justify-center rounded-full bg-muted">
                    {uploading ? <LoaderCircleIcon className="size-4.5 animate-spin" /> : <FileUpIcon className="size-4.5" />}
                </span>
                <span className="flex min-w-0 flex-1 flex-col gap-0.75">
                    <span className="truncate font-heading text-[19px] leading-tight">
                        {uploading ? `Sending ${uploading} to Documenso…` : "Drop a contract PDF here"}
                    </span>
                    <span className="text-[13px] text-pretty text-muted-foreground">
                        {uploading ? (
                            "Its placeholders become signature fields."
                        ) : (
                            <>
                                It goes to Documenso as a draft, ready to be sent to the client. You can also{" "}
                                <span className="text-foreground underline underline-offset-3">choose a file</span>.
                            </>
                        )}
                    </span>
                    {message && <span className="text-[13px] text-destructive">{message}</span>}
                </span>
            </button>
            <input
                ref={inputRef}
                id="contract-pdf"
                type="file"
                accept="application/pdf,.pdf"
                className="sr-only"
                tabIndex={-1}
                onChange={(event) => {
                    if (event.target.files?.length) {
                        pick(event.target.files)
                    }
                    event.target.value = ""
                }}
            />

            <DropVeil visible={dragging} title="Drop to add a contract" hint="It goes to Documenso as a draft" />
        </>
    )
}
