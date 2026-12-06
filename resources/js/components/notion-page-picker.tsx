import { useEffect, useState } from "react"
import { ChevronDownIcon, ChevronUpIcon, ExternalLinkIcon, FileTextIcon, SearchIcon, XIcon } from "lucide-react"

import { Badge } from "@/components/ui/badge"
import { Skeleton } from "@/components/ui/skeleton"
import { formatShortDate } from "@/lib/datetime"

export type NotionPage = {
    id: string
    title: string
    url: string
    date: string | null
    status: string | null
    /** First name and last name of the rental's client, as far as the page holds them. */
    client_name: string | null
    client_email: string | null
}

type PickerProps = {
    value: NotionPage | null
    onChange: (page: NotionPage | null) => void
    /** Opens on the search rather than collapsed, unless a page is already picked. */
    defaultOpen?: boolean
    /** Searches only the pages dated today or later and not closed: the rentals a contract may still be sent for. */
    upcoming?: boolean
}

const boxClass = "flex h-10 w-full items-center gap-2.25 rounded-md border border-input px-3 text-sm"
const iconButtonClass = "flex size-7 shrink-0 items-center justify-center rounded-sm text-muted-foreground hover:bg-muted hover:text-foreground"

/** Select-like search over the Notion pages: collapsed, searching, or showing the picked page. */
export function NotionPagePicker({ value, onChange, defaultOpen = false, upcoming = false }: PickerProps) {
    const [searching, setSearching] = useState(defaultOpen && value === null)
    const [query, setQuery] = useState("")
    const [pages, setPages] = useState<NotionPage[] | null>(null)
    const [failed, setFailed] = useState(false)
    const [loading, setLoading] = useState(false)

    useEffect(() => {
        if (!searching) {
            return
        }

        setLoading(true)
        const controller = new AbortController()
        const timer = setTimeout(() => {
            fetch(route("admin.notion.pages", upcoming ? { search: query, upcoming: 1 } : { search: query }), { headers: { Accept: "application/json" }, signal: controller.signal })
                .then((response) => response.ok ? response.json() : Promise.reject(new Error(`HTTP ${response.status}`)))
                .then((found: NotionPage[]) => {
                    setFailed(false)
                    setPages(found)
                    setLoading(false)
                })
                .catch((error: Error) => {
                    if (error.name !== "AbortError") {
                        setFailed(true)
                        setPages([])
                        setLoading(false)
                    }
                })
        }, 250)

        return () => {
            clearTimeout(timer)
            controller.abort()
        }
    }, [query, searching, upcoming])

    if (value) {
        return (
            <div className={`${boxClass} pr-1`}>
                <FileTextIcon className="size-3.5 shrink-0 text-muted-foreground" />
                <span className="flex min-w-0 flex-1 items-baseline gap-2 overflow-hidden whitespace-nowrap">
                    <span className="truncate font-medium">{value.title}</span>
                    {value.date && <span className="truncate text-xs text-muted-foreground">{formatShortDate(value.date, false)}</span>}
                </span>
                {value.status && <Badge variant="neutral">{value.status}</Badge>}
                <a href={value.url} target="_blank" rel="noopener" aria-label="Open in Notion" className={iconButtonClass}>
                    <ExternalLinkIcon className="size-3" />
                </a>
                <button type="button" aria-label="Remove page" className={iconButtonClass} onClick={() => onChange(null)}>
                    <XIcon className="size-3" />
                </button>
            </div>
        )
    }

    if (!searching) {
        return (
            <button
                type="button"
                className={`${boxClass} text-left text-muted-foreground hover:border-ring hover:text-foreground`}
                onClick={() => {
                    setQuery("")
                    setPages(null)
                    setSearching(true)
                }}
            >
                <FileTextIcon className="size-3.5 shrink-0" />
                <span className="flex-1 truncate">Link a Notion page…</span>
                <ChevronDownIcon className="size-3 shrink-0" />
            </button>
        )
    }

    return (
        <div className="space-y-2">
            <div className="overflow-hidden rounded-md border border-input">
                <label className="flex items-center gap-2.25 border-b px-3 text-muted-foreground">
                    <SearchIcon className="size-3.5 shrink-0" />
                    <span className="sr-only">Search a Notion page</span>
                    <input
                        autoFocus
                        value={query}
                        placeholder="Client, place or date…"
                        className="min-w-0 flex-1 bg-transparent py-2.5 text-sm text-foreground outline-none"
                        onChange={(event) => setQuery(event.target.value)}
                    />
                    <button type="button" aria-label="Collapse search" className={`${iconButtonClass} -mr-1.5`} onClick={() => setSearching(false)}>
                        <ChevronUpIcon className="size-3" />
                    </button>
                </label>
                <div className="flex max-h-58 flex-col overflow-y-auto">
                    {(pages === null || loading) && (
                        <div className="space-y-2 p-3">
                            <Skeleton className="h-4 w-2/3" />
                            <Skeleton className="h-4 w-1/2" />
                        </div>
                    )}
                    {!loading && pages?.map((page) => (
                        <button
                            key={page.id}
                            type="button"
                            className="flex items-center gap-2.5 px-3 py-2 text-left hover:bg-muted"
                            onClick={() => {
                                onChange(page)
                                setSearching(false)
                            }}
                        >
                            <FileTextIcon className="size-3.75 shrink-0 text-muted-foreground" />
                            <span className="flex min-w-0 flex-1 flex-col gap-0.5">
                                <span className="truncate text-sm font-medium">{page.title}</span>
                                {page.date && <span className="truncate text-xs text-muted-foreground">{formatShortDate(page.date, false)}</span>}
                            </span>
                            {page.status && <Badge variant="neutral">{page.status}</Badge>}
                        </button>
                    ))}
                    {!loading && pages?.length === 0 && (
                        <span className={`px-3.5 py-5.5 text-center text-sm ${failed ? "text-destructive" : "text-muted-foreground"}`}>
                            {failed ? "Notion is unreachable" : "No page matches."}
                        </span>
                    )}
                </div>
            </div>
            {!loading && pages && pages.length > 0 && (
                <span className="text-xs text-muted-foreground">
                    {pages.length >= 10 ? "10+ pages" : `${pages.length} ${pages.length === 1 ? "page" : "pages"}`} found in Notion
                </span>
            )}
        </div>
    )
}
