import { useState } from "react"
import { router } from "@inertiajs/react"
import { toast } from "sonner"

import { Badge } from "@/components/ui/badge"
import { Button } from "@/components/ui/button"
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from "@/components/ui/dialog"
import { formatShortDate, timeAgo } from "@/lib/datetime"
import { onAnyFailure } from "@/lib/request-failure"

/** An AI client the signed-in user let in, see the ConnectedApps service. */
export type ConnectedApp = {
    id: string
    name: string
    host: string
    can_write: boolean
    connected_at: string | null
    last_used_at: string | null
}

type ConnectedAppsDialogProps = {
    apps: ConnectedApp[]
    open: boolean
    onOpenChange: (open: boolean) => void
}

export function ConnectedAppsDialog({ apps, open, onOpenChange }: ConnectedAppsDialogProps) {
    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="flex max-h-[86vh] flex-col gap-0 overflow-hidden p-0 sm:max-w-[580px]">
                <DialogHeader className="border-b py-5 pr-12 pl-6">
                    <DialogTitle className="text-[26px] leading-[1.1]">Connected apps</DialogTitle>
                    <DialogDescription className="text-[13px]">
                        Apps allowed to access your account through MCP.
                    </DialogDescription>
                </DialogHeader>
                <div className="min-h-0 flex-1 overflow-y-auto px-6 py-1.5">
                    {apps.length > 0 ? (
                        <ul className="divide-y">
                            {apps.map((app) => <ConnectedAppRow key={app.id} app={app} />)}
                        </ul>
                    ) : (
                        <div className="flex flex-col items-center gap-2 px-3 py-11 text-center">
                            <p className="font-heading text-[22px] leading-tight">No connected apps</p>
                            <p className="max-w-[40ch] text-[13px] text-muted-foreground">
                                The apps you allow through MCP will appear here.
                            </p>
                        </div>
                    )}
                </div>
                <p className="border-t px-6 py-3.5 text-xs leading-relaxed text-muted-foreground">
                    A revoked app is disconnected right away. To use it again, you will have to allow it again.
                </p>
            </DialogContent>
        </Dialog>
    )
}

function ConnectedAppRow({ app }: { app: ConnectedApp }) {
    const [asking, setAsking] = useState(false)
    const [revoking, setRevoking] = useState(false)

    const details = [
        app.host,
        app.connected_at && `connected ${formatShortDate(app.connected_at, false)}`,
        app.last_used_at && `used ${timeAgo(app.last_used_at, "en")}`,
    ].filter(Boolean).join(" · ")

    const access = ["View galleries", ...(app.can_write ? ["Create and edit galleries"] : []), "Team names"]

    const revoke = () => {
        router.delete(route("admin.connected-apps.destroy", app.id), {
            only: ["connectedApps"],
            preserveScroll: true,
            onStart: () => setRevoking(true),
            onSuccess: () => toast(`Access of ${app.name} revoked`),
            ...onAnyFailure(() => toast.error("The access could not be revoked. Try again.")),
            onFinish: () => setRevoking(false),
        })
    }

    return (
        <li className="flex flex-col gap-3 py-4">
            <div className="flex items-start gap-3.5">
                <span aria-hidden="true" className="flex size-10 shrink-0 items-center justify-center rounded-lg bg-muted text-[15px] font-semibold">
                    {app.name.charAt(0).toUpperCase()}
                </span>
                <div className="flex min-w-0 flex-1 flex-col gap-1">
                    <span className="font-medium wrap-anywhere">{app.name}</span>
                    <span className="text-xs text-muted-foreground">{details}</span>
                    <div className="mt-1 flex flex-wrap gap-1">
                        {access.map((label) => (
                            <Badge key={label} variant="secondary" className="text-[11px] font-normal">{label}</Badge>
                        ))}
                    </div>
                </div>
                {!asking && (
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        aria-label={`Revoke ${app.name}`}
                        className="border-destructive/40 text-destructive hover:border-destructive hover:bg-destructive hover:text-card"
                        onClick={() => setAsking(true)}
                    >
                        Revoke
                    </Button>
                )}
            </div>
            {asking && (
                <div className="flex flex-wrap items-center justify-end gap-2 rounded-md bg-destructive/7 px-3.5 py-3 sm:ml-13.5">
                    <p className="min-w-[180px] flex-1 text-[13px] text-pretty">
                        Revoke the access of {app.name}?
                    </p>
                    <Button type="button" variant="outline" autoFocus onClick={() => setAsking(false)}>
                        Cancel
                    </Button>
                    <Button
                        type="button"
                        className="bg-destructive text-card hover:bg-destructive/90"
                        disabled={revoking}
                        onClick={revoke}
                    >
                        Revoke access
                    </Button>
                </div>
            )}
        </li>
    )
}
