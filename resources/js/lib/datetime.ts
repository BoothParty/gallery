const DAY = 24 * 60 * 60 * 1000

/**
 * "14 oct. 2026", with the time when the instant is less than a day away,
 * so a transfer created this morning still reads "14 oct. 2026, 10:42".
 */
export function formatShortDate(iso: string, withRecentTime = true): string {
    const date = new Date(iso)

    if (Number.isNaN(date.getTime())) {
        return iso
    }

    const recent = withRecentTime && Math.abs(Date.now() - date.getTime()) < DAY

    return new Intl.DateTimeFormat("fr-FR", {
        day: "numeric",
        month: "short",
        year: "numeric",
        ...(recent && { hour: "2-digit", minute: "2-digit" }),
    }).format(date)
}

export type ExpiryState = "none" | "active" | "soon" | "expired"

/** Where an expiry date stands: soon means within the next seven days. */
export function expiryState(expireAt: string | null): ExpiryState {
    if (!expireAt) {
        return "none"
    }

    const left = new Date(expireAt).getTime() - Date.now()

    return left <= 0 ? "expired" : left < 7 * DAY ? "soon" : "active"
}

/** Adds the Online / Expired state the admin tables show and filter on. */
export function withOnlineState<TRow extends { expire_at: string | null }>(rows: TRow[]) {
    return rows.map((row) => ({
        ...row,
        state: expiryState(row.expire_at) === "expired" ? "Expired" as const : "Online" as const,
    }))
}

/** "il y a 2 heures", to the minute, hour or day. */
export function timeAgo(iso: string, locale = "fr-FR"): string {
    const relativeTime = new Intl.RelativeTimeFormat(locale, { numeric: "auto" })
    const minutes = Math.round((new Date(iso).getTime() - Date.now()) / 60_000)

    if (minutes > -60) {
        return relativeTime.format(minutes, "minute")
    }

    if (minutes > -24 * 60) {
        return relativeTime.format(Math.round(minutes / 60), "hour")
    }

    return relativeTime.format(Math.round(minutes / (24 * 60)), "day")
}
