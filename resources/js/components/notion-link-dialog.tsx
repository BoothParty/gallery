import { useState } from "react"
import { router } from "@inertiajs/react"

import { NotionPagePicker, type NotionPage } from "@/components/notion-page-picker"
import { Button } from "@/components/ui/button"
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from "@/components/ui/dialog"

/** What a model using the HasNotionPage trait hands over through notionLinkData(). */
export type NotionLinkData = { title: string, description: string, page: NotionPage | null }

/**
 * The model being linked, and where its page is saved: the route takes `{ page_id: string | null }`.
 * `upcoming` narrows the search to the rentals still to come, see NotionPagePicker.
 */
export type NotionLinkTarget = { link: NotionLinkData, updateUrl: string, upcoming?: boolean }

/** Links any model to a Notion page; open while `target` is set. */
export function NotionLinkDialog({ target, onClose }: { target: NotionLinkTarget | null, onClose: () => void }) {
    // The last target stays on screen while the dialog fades out.
    const [shown, setShown] = useState(target)

    if (target && (target.link !== shown?.link || target.updateUrl !== shown?.updateUrl)) {
        setShown(target)
    }

    return (
        <Dialog open={target !== null} onOpenChange={(isOpen) => !isOpen && onClose()}>
            <DialogContent>
                {shown && <NotionLinkForm target={shown} onClose={onClose} />}
            </DialogContent>
        </Dialog>
    )
}

function NotionLinkForm({ target, onClose }: { target: NotionLinkTarget, onClose: () => void }) {
    const [draft, setDraft] = useState(target.link.page)
    const [saving, setSaving] = useState(false)
    const [error, setError] = useState<string | null>(null)

    const save = () => {
        router.put(target.updateUrl, { page_id: draft?.id ?? null }, {
            preserveScroll: true,
            onStart: () => setSaving(true),
            onSuccess: onClose,
            onError: (errors) => setError(errors.page_id ?? null),
            onFinish: () => setSaving(false),
        })
    }

    return (
        <>
            <DialogHeader>
                <DialogTitle>{target.link.title}</DialogTitle>
                <DialogDescription>{target.link.description}</DialogDescription>
            </DialogHeader>
            <NotionPagePicker
                defaultOpen
                upcoming={target.upcoming}
                value={draft}
                onChange={(page) => {
                    setDraft(page)
                    setError(null)
                }}
            />
            {error && <p className="text-sm text-destructive">{error}</p>}
            <div className="flex justify-end gap-2">
                <Button type="button" variant="outline" onClick={onClose}>
                    Cancel
                </Button>
                <Button type="button" disabled={saving} onClick={save}>
                    {draft ? "Save" : "Save without page"}
                </Button>
            </div>
        </>
    )
}
