import { useState } from "react"
import { CalendarIcon } from "lucide-react"

import { Button } from "@/components/ui/button"
import { Calendar } from "@/components/ui/calendar"
import { Popover, PopoverContent, PopoverTrigger } from "@/components/ui/popover"
import { formatShortDate } from "@/lib/datetime"

const EXPIRY_CHOICES = [
    { days: 0, label: "No expiry" },
    { days: 7, label: "7 days" },
    { days: 30, label: "30 days" },
    { days: 90, label: "90 days" },
]

/** A number of days from now (0 = no expiry), or an exact ISO instant picked as a custom date. */
export type ExpirySelection = number | string

/** The expiry to send to the server for a selection. */
export const expireAtFor = (selection: ExpirySelection): string | null =>
    typeof selection === "string"
        ? selection
        : selection ? new Date(Date.now() + selection * 86_400_000).toISOString() : null

/** The initial selection for a gallery: its current expiry, kept as a custom date. */
export const expirySelectionOf = (expireAt: string | null | undefined): ExpirySelection => expireAt ?? 0

/** How long a gallery stays online: a few durations, or a custom date from the calendar. */
export function ExpiryChoice({ value, onChange }: {
    value: ExpirySelection,
    onChange: (selection: ExpirySelection) => void,
}) {
    const [calendarOpen, setCalendarOpen] = useState(false)
    const customDate = typeof value === "string" ? new Date(value) : undefined
    const expireAt = expireAtFor(value)

    return (
        <div className="space-y-2">
            <p className="text-sm font-medium">Available for</p>
            <div className="flex flex-wrap gap-1.5">
                {EXPIRY_CHOICES.map((choice) => (
                    <Button
                        key={choice.days}
                        type="button"
                        size="sm"
                        variant={value === choice.days ? "default" : "outline"}
                        aria-pressed={value === choice.days}
                        className="rounded-full"
                        onClick={() => onChange(choice.days)}
                    >
                        {choice.label}
                    </Button>
                ))}
                <Popover open={calendarOpen} onOpenChange={setCalendarOpen}>
                    <PopoverTrigger asChild>
                        <Button
                            type="button"
                            size="sm"
                            variant={customDate ? "default" : "outline"}
                            aria-pressed={customDate !== undefined}
                            className="rounded-full"
                        >
                            <CalendarIcon data-icon="inline-start" />
                            {customDate ? formatShortDate(value as string, false) : "Custom date"}
                        </Button>
                    </PopoverTrigger>
                    <PopoverContent className="w-auto p-0" align="start">
                        <Calendar
                            mode="single"
                            required
                            selected={customDate}
                            defaultMonth={customDate}
                            disabled={{ before: new Date() }}
                            onSelect={(date) => {
                                // The gallery stays online until the end of the chosen day.
                                date.setHours(23, 59, 59)
                                onChange(date.toISOString())
                                setCalendarOpen(false)
                            }}
                        />
                    </PopoverContent>
                </Popover>
            </div>
            <p className="text-xs text-muted-foreground">
                {!expireAt
                    ? "The link stays available with no time limit."
                    : new Date(expireAt).getTime() < Date.now()
                      ? `The link expired on ${formatShortDate(expireAt, false)}.`
                      : `The link will expire on ${formatShortDate(expireAt, false)}.`}
            </p>
        </div>
    )
}
