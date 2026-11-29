import { useCallback, useEffect, useRef, useState, type ComponentType } from "react"
import { router } from "@inertiajs/react"
import {
    CalendarIcon,
    CircleDotIcon,
    ExternalLinkIcon,
    HashIcon,
    ListIcon,
    MailIcon,
    RefreshCwIcon,
    SignatureIcon,
    SquareCheckIcon,
    TextCursorInputIcon,
    TriangleAlertIcon,
    TypeIcon,
    UserIcon,
} from "lucide-react"

import { FormField } from "@/components/form-field"
import { NotionPagePicker, type NotionPage } from "@/components/notion-page-picker"
import { Button } from "@/components/ui/button"
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from "@/components/ui/dialog"
import { Input } from "@/components/ui/input"
import { Skeleton } from "@/components/ui/skeleton"
import { xsrfHeaders } from "@/lib/upload-queue"

type ReviewField = {
    type: string
    label: string | null
    page: number
    required: boolean
    read_only: boolean
}

type ReviewSigner = {
    id: number
    /** Null while Documenso still holds the placeholder recipient. */
    name: string | null
    email: string | null
    fields: ReviewField[]
}

type Review = {
    title: string
    edit_url: string
    signers: ReviewSigner[]
    issues: string[]
}

type Errors = Partial<Record<"signer_name" | "signer_email" | "contract", string>>

const FIELD_TYPES: Record<string, { label: string, icon: ComponentType<{ className?: string }> }> = {
    SIGNATURE: { label: "Signature", icon: SignatureIcon },
    FREE_SIGNATURE: { label: "Signature", icon: SignatureIcon },
    INITIALS: { label: "Initials", icon: TypeIcon },
    NAME: { label: "Name", icon: UserIcon },
    EMAIL: { label: "Email", icon: MailIcon },
    DATE: { label: "Date", icon: CalendarIcon },
    TEXT: { label: "Text", icon: TextCursorInputIcon },
    NUMBER: { label: "Number", icon: HashIcon },
    RADIO: { label: "Choice", icon: CircleDotIcon },
    CHECKBOX: { label: "Checkbox", icon: SquareCheckIcon },
    DROPDOWN: { label: "Dropdown", icon: ListIcon },
}

type ContractReviewDialogProps = {
    /** The draft under review; null keeps the dialog closed. */
    contractId: number | null
    /** The Notion page the draft is already linked to, by the API or the ⋯ menu. */
    notionPage: NotionPage | null
    /** Hides the Notion page without a Notion token. */
    notionEnabled: boolean
    onClose: () => void
}

/**
 * Shows what Documenso made of the dropped PDF, then sends it to the client.
 * The draft is read again whenever the window gets the focus back, so fields
 * placed by hand in Documenso show up on return.
 */
export function ContractReviewDialog({ contractId, notionPage, notionEnabled, onClose }: ContractReviewDialogProps) {
    const [review, setReview] = useState<Review | null>(null)
    const [loadError, setLoadError] = useState<string | null>(null)
    const [refreshing, setRefreshing] = useState(false)
    const [name, setName] = useState("")
    const [email, setEmail] = useState("")
    const [errors, setErrors] = useState<Errors>({})
    const [linkedPage, setLinkedPage] = useState<NotionPage | null>(null)
    const [notionError, setNotionError] = useState<string | null>(null)
    const [sending, setSending] = useState(false)
    // Only the latest read may land: an older one, for this draft or the previous one, is dropped.
    const latestLoad = useRef(0)

    const load = useCallback(async (id: number) => {
        const ticket = ++latestLoad.current
        setRefreshing(true)

        try {
            const response = await fetch(route("admin.contracts.review", id), { headers: xsrfHeaders() })
            const json = await response.json().catch(() => null)

            if (ticket !== latestLoad.current) {
                return
            }

            if (!response.ok) {
                setLoadError(json?.message ?? `HTTP ${response.status}`)

                return
            }

            setLoadError(null)
            setReview(json)
            // Whatever was set in Documenso fills the form, without overwriting what was typed here.
            setName((current) => current || json.signers[0]?.name || "")
            setEmail((current) => current || json.signers[0]?.email || "")
        } catch {
            if (ticket === latestLoad.current) {
                setLoadError("The draft could not be read. Check your connection and try again.")
            }
        } finally {
            if (ticket === latestLoad.current) {
                setRefreshing(false)
            }
        }
    }, [])

    useEffect(() => {
        setReview(null)
        setLoadError(null)
        setName("")
        setEmail("")
        setErrors({})
        setLinkedPage(notionPage)
        setNotionError(null)
        latestLoad.current++

        if (contractId === null) {
            return
        }

        void load(contractId)

        const onFocus = () => void load(contractId)
        window.addEventListener("focus", onFocus)

        return () => window.removeEventListener("focus", onFocus)
        // The linked page is read when another draft opens, not again on each reload of the rows.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [contractId, load])

    /** Saved at once, like the ⋯ menu does: a draft closed unsent keeps its page. */
    const linkPage = (page: NotionPage | null) => {
        if (contractId === null) {
            return
        }

        const previous = linkedPage
        setLinkedPage(page)
        setNotionError(null)
        router.put(route("admin.contracts.notion-page", contractId), { page_id: page?.id ?? null }, {
            preserveScroll: true,
            preserveState: true,
            only: ["rows"],
            onError: (pageErrors) => {
                setLinkedPage(previous)
                setNotionError(pageErrors.page_id ?? "The Notion page could not be saved.")
            },
        })
    }

    const send = async () => {
        if (contractId === null) {
            return
        }

        setSending(true)
        setErrors({})

        try {
            const response = await fetch(route("admin.contracts.send", contractId), {
                method: "POST",
                headers: { ...xsrfHeaders(), "Content-Type": "application/json" },
                body: JSON.stringify({ signer_name: name, signer_email: email }),
            })
            const json = await response.json().catch(() => null)

            if (!response.ok) {
                const fieldErrors = Object.fromEntries(
                    Object.entries((json?.errors ?? {}) as Record<string, string[]>).map(([key, messages]) => [key, messages[0]]),
                )
                setErrors(Object.keys(fieldErrors).length ? fieldErrors : { contract: json?.message ?? `HTTP ${response.status}` })

                return
            }

            onClose()
            router.reload({ only: ["rows"] })
        } catch {
            setErrors({ contract: "The contract could not be sent. Check your connection and try again." })
        } finally {
            setSending(false)
        }
    }

    const discard = () => {
        if (contractId !== null && window.confirm("Delete this draft? Its Documenso envelope is deleted too.")) {
            router.delete(route("admin.contracts.destroy", contractId), { onSuccess: onClose })
        }
    }

    const issues = review?.issues ?? []
    const canSend = review !== null && issues.length === 0 && name.trim() !== "" && email.trim() !== "" && !sending

    return (
        <Dialog open={contractId !== null} onOpenChange={(open) => !open && onClose()}>
            <DialogContent data-contract-review className="sm:max-w-[560px]">
                <DialogHeader>
                    <DialogTitle>Send for signature</DialogTitle>
                    <DialogDescription>
                        {review ? review.title : "Reading the draft from Documenso…"}
                    </DialogDescription>
                </DialogHeader>

                {loadError && (
                    <div className="flex items-center justify-between gap-3 rounded-md bg-destructive/8 px-3.5 py-3 text-sm text-destructive">
                        <span>{loadError}</span>
                        <Button type="button" size="sm" variant="outline" onClick={() => contractId !== null && void load(contractId)}>
                            Retry
                        </Button>
                    </div>
                )}

                {!review && !loadError && (
                    <div className="space-y-2.5">
                        <Skeleton className="h-4 w-1/3" />
                        <Skeleton className="h-9 w-full" />
                        <Skeleton className="h-9 w-full" />
                        <Skeleton className="h-9 w-2/3" />
                    </div>
                )}

                {review && (
                    <>
                        {review.signers.map((signer, index) => (
                            <section key={signer.id} className="space-y-2">
                                <h3 className="text-sm font-medium">
                                    {index === 0 ? "Fields for the client" : `Fields for signer ${index + 1}`}
                                    <span className="ml-1.5 font-normal text-muted-foreground">({signer.fields.length})</span>
                                </h3>
                                <ul className="divide-y rounded-md border" data-contract-fields>
                                    {signer.fields.map((field, fieldIndex) => {
                                        const type = FIELD_TYPES[field.type] ?? { label: field.type, icon: TextCursorInputIcon }

                                        return (
                                            <li key={fieldIndex} className="flex items-center gap-3 px-3 py-2 text-sm">
                                                <type.icon className="size-4 shrink-0 text-muted-foreground" />
                                                <span className="min-w-0 flex-1 truncate">
                                                    {type.label}
                                                    {field.label && <span className="text-muted-foreground"> · {field.label}</span>}
                                                </span>
                                                {field.read_only && <span className="text-xs text-muted-foreground">Pre-filled</span>}
                                                {field.required && !field.read_only && <span className="text-xs text-muted-foreground">Required</span>}
                                                <span className="w-12 shrink-0 text-right text-xs text-muted-foreground">Page {field.page}</span>
                                            </li>
                                        )
                                    })}
                                    {signer.fields.length === 0 && (
                                        <li className="px-3 py-2 text-sm text-muted-foreground">No field.</li>
                                    )}
                                </ul>
                            </section>
                        ))}

                        {issues.length > 0 && (
                            <div data-contract-issues className="flex gap-2.5 rounded-md bg-destructive/8 px-3.5 py-3 text-sm text-destructive">
                                <TriangleAlertIcon className="mt-0.5 size-4 shrink-0" />
                                <ul className="space-y-1">
                                    {issues.map((issue) => <li key={issue}>{issue}</li>)}
                                </ul>
                            </div>
                        )}

                        <div className="flex flex-wrap items-center justify-between gap-2 rounded-md bg-muted/60 px-3.5 py-3">
                            <span className="text-[13px] text-muted-foreground">
                                {issues.length > 0 ? "Fix it in Documenso: this list updates when you come back." : "A field missing or misplaced? Fix it in Documenso."}
                            </span>
                            <span className="flex gap-1.5">
                                <Button type="button" size="sm" variant="ghost" disabled={refreshing} onClick={() => contractId !== null && void load(contractId)}>
                                    <RefreshCwIcon className={refreshing ? "animate-spin" : undefined} />
                                    <span className="sr-only">Refresh</span>
                                </Button>
                                <Button type="button" size="sm" variant="outline" asChild>
                                    <a href={review.edit_url} target="_blank" rel="noreferrer">
                                        Open in Documenso
                                        <ExternalLinkIcon />
                                    </a>
                                </Button>
                            </span>
                        </div>

                        <div className="grid gap-4 sm:grid-cols-2">
                            <FormField id="signer-name" label="Client name" error={errors.signer_name}>
                                <Input id="signer-name" value={name} placeholder="Camille Martin" onChange={(event) => setName(event.target.value)} />
                            </FormField>
                            <FormField id="signer-email" label="Client email" error={errors.signer_email}>
                                <Input
                                    id="signer-email"
                                    type="email"
                                    value={email}
                                    placeholder="camille@example.com"
                                    onChange={(event) => setEmail(event.target.value)}
                                />
                            </FormField>
                        </div>

                        {notionEnabled && (
                            <div className="space-y-2">
                                <p className="text-sm font-medium">
                                    Notion page <span className="font-normal text-muted-foreground">(optional)</span>
                                </p>
                                <NotionPagePicker upcoming value={linkedPage} onChange={linkPage} />
                                {notionError && <p className="text-sm text-destructive">{notionError}</p>}
                            </div>
                        )}

                        {errors.contract && <p className="text-sm text-destructive">{errors.contract}</p>}

                        <div className="flex flex-wrap items-center gap-2">
                            <Button type="button" variant="ghost" className="mr-auto text-destructive hover:text-destructive" onClick={discard}>
                                Delete draft
                            </Button>
                            <Button type="button" variant="outline" onClick={onClose}>
                                Close
                            </Button>
                            <Button type="button" disabled={!canSend} onClick={() => void send()}>
                                {sending ? "Sending…" : "Send to client"}
                            </Button>
                        </div>
                    </>
                )}
            </DialogContent>
        </Dialog>
    )
}
