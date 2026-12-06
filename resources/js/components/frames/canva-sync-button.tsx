import { router } from "@inertiajs/react"
import { ChevronDownIcon, RefreshCwIcon } from "lucide-react"

import type { CanvaState } from "@/components/frames/types"
import { Button } from "@/components/ui/button"
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from "@/components/ui/dropdown-menu"
import { cn } from "@/lib/utils"

type CanvaSyncButtonProps = {
    canva: CanvaState
    /** Starts a sync; absent while the sync cannot be started from here. */
    onSync?: () => void
}

/**
 * Connect to Canva while the app is not connected, then sync the frames
 * folder, with a menu to disconnect. Nothing at all when Canva is not
 * configured.
 */
export function CanvaSyncButton({ canva, onSync }: CanvaSyncButtonProps) {
    if (!canva.enabled) {
        return null
    }

    if (!canva.connected) {
        return (
            <Button asChild variant="outline">
                {/* A full page load: Canva's consent page is not an Inertia visit. */}
                <a href={route("admin.canva.connect")} data-canva-connect>Connect Canva</a>
            </Button>
        )
    }

    return (
        <div className="flex">
            <Button
                variant="outline"
                className="rounded-r-none"
                disabled={canva.syncing || !onSync}
                data-syncing={canva.syncing}
                onClick={onSync}
            >
                <RefreshCwIcon className={cn(canva.syncing && "animate-spin")} />
                Sync
            </Button>
            <DropdownMenu>
                <DropdownMenuTrigger asChild>
                    <Button variant="outline" size="icon-lg" className="-ml-px rounded-l-none" aria-label="Canva sync options">
                        <ChevronDownIcon />
                    </Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="end">
                    <DropdownMenuItem onSelect={() => router.delete(route("admin.canva.connection.destroy"))}>
                        Disconnect Canva
                    </DropdownMenuItem>
                </DropdownMenuContent>
            </DropdownMenu>
        </div>
    )
}
