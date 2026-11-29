import { useMemo, useState } from "react"
import { router } from "@inertiajs/react"

import { AdminLayout, type SidebarData } from "@/components/admin-layout"
import { ContractDropZone } from "@/components/contracts/contract-drop-zone"
import { ContractReviewDialog } from "@/components/contracts/contract-review-dialog"
import { CopyButton } from "@/components/copy-button"
import { DataTable, dataColumn, type RowAction } from "@/components/data-table"
import { NotionLinkDialog, type NotionLinkData } from "@/components/notion-link-dialog"
import { notionPageColumn, notionRowActions } from "@/components/notion-page-column"
import { Badge } from "@/components/ui/badge"
import { Button } from "@/components/ui/button"
import { xsrfHeaders } from "@/lib/upload-queue"

type ContractStatus = "draft" | "sent" | "signed" | "rejected"

type ContractRow = {
    id: number
    title: string
    status: ContractStatus
    signer_name: string | null
    signer_email: string | null
    created_at: string | null
    sent_at: string | null
    signed_at: string | null
    /** The client's signing page, once the contract is sent. */
    signing_page_url: string | null
    notion_link: NotionLinkData
}

type PageProps = SidebarData & { rows: ContractRow[], notion_enabled: boolean }

const STATUSES = {
    draft: { label: "Draft", variant: "faded" },
    sent: { label: "Awaiting signature", variant: "neutral" },
    signed: { label: "Signed", variant: "success" },
    rejected: { label: "Rejected", variant: "warning" },
} as const

const buildColumns = (notionEnabled: boolean, onLinkNotion: (contract: ContractRow) => void) => [
    dataColumn<ContractRow>("title", "Contract", {
        cell: (contract) => (
            <div className="flex min-w-0 flex-col gap-0.5">
                <span className="max-w-[320px] truncate font-medium" title={contract.title}>{contract.title}</span>
                <span className="max-w-[320px] truncate text-[13px] text-muted-foreground">
                    {contract.signer_name ? `${contract.signer_name} · ${contract.signer_email}` : "No signer yet"}
                </span>
            </div>
        ),
    }),
    dataColumn<ContractRow>("status", "Status", {
        cell: (contract) => <Badge variant={STATUSES[contract.status].variant}>{STATUSES[contract.status].label}</Badge>,
        value: (contract) => STATUSES[contract.status].label,
    }),
    dataColumn<ContractRow>("signing_page_url", "Client link", {
        cell: (contract) => contract.signing_page_url && <CopyButton value={contract.signing_page_url} label="Copy link" size="sm" />,
    }),
    ...(notionEnabled ? [notionPageColumn<ContractRow>(onLinkNotion)] : []),
    dataColumn<ContractRow>("created_at", "Added", { type: "datetime" }),
    dataColumn<ContractRow>("sent_at", "Sent", { type: "datetime" }),
    dataColumn<ContractRow>("signed_at", "Signed", { type: "datetime" }),
]

export default function ContractsIndex({ rows, notion_enabled: notionEnabled, ...sidebar }: PageProps) {
    const [uploading, setUploading] = useState<string | null>(null)
    const [error, setError] = useState<string | null>(null)
    const [reviewId, setReviewId] = useState<number | null>(null)
    const [notionContract, setNotionContract] = useState<ContractRow | null>(null)
    const columns = useMemo(() => buildColumns(notionEnabled, setNotionContract), [notionEnabled])

    const rowActions: RowAction<ContractRow>[] = [
        { label: "Resume", hidden: (row) => row.status !== "draft", onClick: (row) => setReviewId(row.id) },
        ...(notionEnabled ? notionRowActions<ContractRow>(setNotionContract) : []),
        {
            label: "Delete",
            variant: "destructive",
            // Documenso holds the only copy of a signed contract.
            hidden: (row) => row.status === "signed",
            onClick: (row) => {
                if (window.confirm("Delete this contract? Its Documenso envelope is deleted too.")) {
                    router.delete(route("admin.contracts.destroy", row.id))
                }
            },
        },
    ]

    const upload = async (pdf: File) => {
        setUploading(pdf.name)
        setError(null)

        const body = new FormData()
        body.append("pdf", pdf)

        try {
            const response = await fetch(route("admin.contracts.store"), { method: "POST", headers: xsrfHeaders(), body })
            const json = await response.json().catch(() => null)

            if (!response.ok) {
                setError(json?.errors?.pdf?.[0] ?? json?.message ?? `HTTP ${response.status}`)

                return
            }

            router.reload({ only: ["rows"] })
            setReviewId(json.id)
        } catch {
            setError("The contract could not be sent. Check your connection and try again.")
        } finally {
            setUploading(null)
        }
    }

    return (
        <AdminLayout
            title="Administration / Contracts"
            sidebar={sidebar}
            description="Rental contracts put up for signature. Documenso keeps the PDF, the client signs on our page."
            actions={
                <Button disabled={uploading !== null} onClick={() => document.getElementById("contract-pdf")?.click()}>
                    New contract
                </Button>
            }
        >
            <ContractDropZone enabled={reviewId === null} uploading={uploading} error={error} onPick={(pdf) => void upload(pdf)} />

            <DataTable data={rows} columns={columns} emptyMessage="No contracts yet." rowActions={rowActions} />

            <ContractReviewDialog
                contractId={reviewId}
                notionPage={rows.find((row) => row.id === reviewId)?.notion_link.page ?? null}
                notionEnabled={notionEnabled}
                onClose={() => setReviewId(null)}
            />

            <NotionLinkDialog
                target={notionContract && {
                    link: notionContract.notion_link,
                    updateUrl: route("admin.contracts.notion-page", notionContract.id),
                    upcoming: true,
                }}
                onClose={() => setNotionContract(null)}
            />
        </AdminLayout>
    )
}
