import { FormEvent, useMemo, useState } from "react"
import { useForm } from "@inertiajs/react"

import { AdminLayout, type SidebarData } from "@/components/admin-layout"
import { CopyButton } from "@/components/copy-button"
import { DataTable, dataColumn, type RowAction } from "@/components/data-table"
import { FormField } from "@/components/form-field"
import { ORIENTATION_LABELS } from "@/components/frames/frame-rules"
import { segment } from "@/components/frames/frame-ui"
import type { FrameOrientation } from "@/components/frames/types"
import { NotionLinkDialog, type NotionLinkData } from "@/components/notion-link-dialog"
import { notionPageColumn, notionRowActions } from "@/components/notion-page-column"
import { NotionPagePicker, type NotionPage } from "@/components/notion-page-picker"
import { Button } from "@/components/ui/button"
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from "@/components/ui/dialog"
import { Input } from "@/components/ui/input"
import { formatShortDate } from "@/lib/datetime"

type FrameLinkRow = {
    id: number
    client_name: string
    client_email: string
    orientation: FrameOrientation
    views: number
    favorites: number
    last_visited_at: string | null
    created_at: string | null
    public_url: string
    notion_link: NotionLinkData
}

type PageProps = SidebarData & { rows: FrameLinkRow[], notion_enabled: boolean }

const buildColumns = (notionEnabled: boolean, onLinkNotion: (link: FrameLinkRow) => void) => [
    dataColumn<FrameLinkRow>("client_name", "Client", {
        cell: (link) => (
            <div className="flex flex-col">
                <span className="font-medium">{link.client_name}</span>
                <span className="text-[13px] text-muted-foreground">{link.client_email}</span>
            </div>
        ),
    }),
    ...(notionEnabled ? [notionPageColumn(onLinkNotion)] : []),
    dataColumn<FrameLinkRow>("orientation", "Booth", {
        value: (link) => ORIENTATION_LABELS[link.orientation],
        cell: (link) => ORIENTATION_LABELS[link.orientation],
    }),
    dataColumn<FrameLinkRow>("views", "Visits", {
        cell: (link) => (
            <span className="text-[13px] text-muted-foreground">
                {link.views === 0 || !link.last_visited_at
                    ? "Not opened yet"
                    : `${link.views} ${link.views === 1 ? "visit" : "visits"} · last ${formatShortDate(link.last_visited_at)}`}
            </span>
        ),
    }),
    dataColumn<FrameLinkRow>("favorites", "Favorites", {
        cell: (link) => <span className="text-[13px] text-muted-foreground">{link.favorites === 0 ? "None" : link.favorites}</span>,
    }),
    dataColumn<FrameLinkRow>("created_at", "Created", { type: "datetime" }),
    dataColumn<FrameLinkRow>("public_url", "Link", { cell: (link) => <CopyButton value={link.public_url} label="Copy link" size="sm" /> }),
]

/** Null opens the dialog in creation mode, a row opens it on that link. */
type DialogState = { link: FrameLinkRow | null } | null

export default function FrameLinksIndex({ rows, notion_enabled: notionEnabled, ...sidebar }: PageProps) {
    const [dialog, setDialog] = useState<DialogState>(null)
    const [notionFrameLink, setNotionFrameLink] = useState<FrameLinkRow | null>(null)
    const [newNotionPage, setNewNotionPage] = useState<NotionPage | null>(null)
    const form = useForm({ client_name: "", client_email: "", orientation: "portrait" as FrameOrientation })
    const editedLink = dialog?.link ?? null
    const idPrefix = editedLink ? "edit-frame-link" : "create-frame-link"
    const notionPageError = (form.errors as Record<string, string>).notion_page_id

    const columns = useMemo(() => buildColumns(notionEnabled, setNotionFrameLink), [notionEnabled])

    const openDialog = (link: FrameLinkRow | null) => {
        form.clearErrors()
        form.setData({
            client_name: link?.client_name ?? "",
            client_email: link?.client_email ?? "",
            orientation: link?.orientation ?? "portrait",
        })
        setNewNotionPage(null)
        setDialog({ link })
    }

    /** The page fills in the client fields still empty, never one already typed. */
    const pickNotionPage = (page: NotionPage | null) => {
        setNewNotionPage(page)

        if (page) {
            form.setData((data) => ({
                ...data,
                client_name: data.client_name.trim() === "" ? page.client_name ?? "" : data.client_name,
                client_email: data.client_email.trim() === "" ? page.client_email ?? "" : data.client_email,
            }))
        }
    }

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault()

        const options = { onSuccess: () => setDialog(null) }

        if (editedLink) {
            form.transform((data) => data)
            form.put(route("admin.frame-links.update", editedLink.id), options)

            return
        }

        form.transform((data) => ({ ...data, notion_page_id: newNotionPage?.id ?? null }))
        form.post(route("admin.frame-links.store"), options)
    }

    const rowActions: RowAction<FrameLinkRow>[] = [
        { label: "Edit", onClick: openDialog },
        ...(notionEnabled ? notionRowActions<FrameLinkRow>(setNotionFrameLink) : []),
    ]

    return (
        <AdminLayout
            title="Administration / Frame links"
            sidebar={sidebar}
            description="The link each client gets to browse the published frames and pick theirs."
            actions={<Button onClick={() => openDialog(null)}>New link</Button>}
        >
            <DataTable
                data={rows}
                columns={columns}
                emptyMessage="No frame links yet."
                onRowClick={openDialog}
                rowActions={rowActions}
            />

            <Dialog open={dialog !== null} onOpenChange={(open) => !open && setDialog(null)}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>{editedLink ? "Frame link" : "New frame link"}</DialogTitle>
                        <DialogDescription>
                            {editedLink
                                ? "Update the client or the booth. The link already sent keeps working."
                                : "The client gets a link to the frames, sorted for the orientation of their booth."}
                        </DialogDescription>
                    </DialogHeader>

                    <form onSubmit={submit} className="space-y-5">
                        {!editedLink && notionEnabled && (
                            <div className="space-y-2">
                                <p className="text-sm font-medium">
                                    Notion page <span className="font-normal text-muted-foreground">(optional)</span>
                                </p>
                                <NotionPagePicker value={newNotionPage} onChange={pickNotionPage} />
                                {notionPageError && <p className="text-sm text-destructive">{notionPageError}</p>}
                            </div>
                        )}

                        <FormField id={`${idPrefix}-name`} label="Client name" error={form.errors.client_name}>
                            <Input
                                id={`${idPrefix}-name`}
                                value={form.data.client_name}
                                onChange={(event) => form.setData("client_name", event.target.value)}
                                required
                            />
                        </FormField>

                        <FormField id={`${idPrefix}-email`} label="Client email" error={form.errors.client_email}>
                            <Input
                                id={`${idPrefix}-email`}
                                type="email"
                                value={form.data.client_email}
                                onChange={(event) => form.setData("client_email", event.target.value)}
                                required
                            />
                        </FormField>

                        <div className="space-y-2">
                            <p className="text-sm font-medium">Booth orientation</p>
                            <div role="group" aria-label="Booth orientation" className="inline-flex w-fit rounded-md bg-muted p-0.5">
                                {(["portrait", "landscape"] as const).map((orientation) => (
                                    <button
                                        key={orientation}
                                        type="button"
                                        aria-pressed={form.data.orientation === orientation}
                                        className={segment(form.data.orientation === orientation, "rounded px-3 py-1 text-sm whitespace-nowrap")}
                                        onClick={() => form.setData("orientation", orientation)}
                                    >
                                        {ORIENTATION_LABELS[orientation]}
                                    </button>
                                ))}
                            </div>
                            {form.errors.orientation && <p className="text-sm text-destructive">{form.errors.orientation}</p>}
                        </div>

                        {editedLink && (
                            <div className="flex gap-1.5">
                                <Input
                                    aria-label="Link to send"
                                    readOnly
                                    value={editedLink.public_url}
                                    className="bg-background font-mono text-xs"
                                    onFocus={(event) => event.target.select()}
                                />
                                <CopyButton value={editedLink.public_url} />
                            </div>
                        )}

                        <DialogFooter>
                            <Button type="button" variant="outline" onClick={() => setDialog(null)} disabled={form.processing}>
                                Cancel
                            </Button>
                            <Button type="submit" disabled={form.processing}>
                                {editedLink ? "Update link" : "Create link"}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            <NotionLinkDialog
                target={notionFrameLink && {
                    link: notionFrameLink.notion_link,
                    updateUrl: route("admin.frame-links.notion-page", notionFrameLink.id),
                }}
                onClose={() => setNotionFrameLink(null)}
            />
        </AdminLayout>
    )
}
