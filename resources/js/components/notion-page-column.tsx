import { FileTextIcon, PlusIcon } from "lucide-react"

import { dataColumn, type RowAction } from "@/components/data-table"
import { type NotionLinkData } from "@/components/notion-link-dialog"
import { Button } from "@/components/ui/button"

type Linkable = { notion_link: NotionLinkData }

/** Column showing the linked Notion page, or a dashed button opening the linking dialog. */
export function notionPageColumn<TRow extends Linkable>(onLink: (row: TRow) => void) {
    return dataColumn<TRow>("notion_link", "Notion page", {
        value: (row) => row.notion_link.page?.title ?? "",
        cell: (row) => row.notion_link.page ? (
            <a
                href={row.notion_link.page.url}
                target="_blank"
                rel="noopener"
                className="flex max-w-56 items-center gap-1.5 text-[13px] hover:underline"
            >
                <FileTextIcon className="size-3.5 shrink-0 text-muted-foreground" />
                <span className="truncate">{row.notion_link.page.title}</span>
            </a>
        ) : (
            <Button type="button" variant="outline" size="sm" className="border-dashed" onClick={() => onLink(row)}>
                <PlusIcon />
                Link a Notion page
            </Button>
        ),
    })
}

/** Row menu entries opening the linking dialog, worded after whether a page is already linked. */
export function notionRowActions<TRow extends Linkable>(onLink: (row: TRow) => void): RowAction<TRow>[] {
    return [
        { label: "Link a Notion page", onClick: onLink, hidden: (row) => row.notion_link.page !== null },
        { label: "Change Notion page", onClick: onLink, hidden: (row) => row.notion_link.page === null },
    ]
}
