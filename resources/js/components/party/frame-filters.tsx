import { useEffect, useRef, useState } from 'react';

import type { CatalogFrame } from '@/components/party/frame-preview';

/** One value of a list frames are classified by: colours come with their swatch, events with a line of help, themes with the frame illustrating them. */
export interface FrameOption {
    id: number;
    label: string;
    hex?: string;
    help?: string | null;
    sample_frame?: string | null;
}

export interface FrameOptions {
    categories: FrameOption[];
    colors: FrameOption[];
    themes: FrameOption[];
}

/** One choice per list at most; null leaves that list out of the filtering. */
export interface FrameFilters {
    category: number | null;
    color: number | null;
    theme: number | null;
    /** Only the frames the client hearted. */
    favorites: boolean;
}

export const NO_FILTERS: FrameFilters = { category: null, color: null, theme: null, favorites: false };

export function matchesFilters(frame: CatalogFrame, filters: FrameFilters, favorites: string[]): boolean {
    return (
        (filters.category === null || frame.categories.includes(filters.category)) &&
        (filters.color === null || frame.colors.includes(filters.color)) &&
        (filters.theme === null || frame.themes.includes(filters.theme)) &&
        (!filters.favorites || favorites.includes(frame.id))
    );
}

export function activeFilterCount(filters: FrameFilters): number {
    return Object.values(filters).filter((value) => value !== null && value !== false).length;
}

/** Only the values at least one frame carries: the others would lead to an empty grid. */
export function usedOptions(options: FrameOptions, frames: CatalogFrame[]): FrameOptions {
    return {
        categories: options.categories.filter((option) => frames.some((frame) => frame.categories.includes(option.id))),
        colors: options.colors.filter((option) => frames.some((frame) => frame.colors.includes(option.id))),
        themes: options.themes.filter((option) => frames.some((frame) => frame.themes.includes(option.id))),
    };
}

export function pillClass(active: boolean, small = false): string {
    return `shrink-0 cursor-pointer rounded-full border whitespace-nowrap transition-colors ${small ? 'px-3 py-1.5 text-xs' : 'px-[15px] py-2 text-[13px]'} ${
        active ? 'border-ink bg-ink text-cream' : 'border-ink/16 text-ink hover:border-ink/40'
    }`;
}

export function Swatch({ hex, size }: { hex: string | undefined; size: number }) {
    return (
        <span
            aria-hidden="true"
            className="block shrink-0 rounded-full shadow-[inset_0_0_0_1px_rgba(23,21,18,0.16)]"
            style={{ width: size, height: size, background: hex ?? 'transparent' }}
        />
    );
}

function CheckIcon({ visible }: { visible: boolean }) {
    return (
        <svg width="12" height="12" viewBox="0 0 12 12" fill="none" stroke="currentColor" strokeWidth="1.7" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true" className={visible ? '' : 'opacity-0'}>
            <path d="M2 6.4 4.6 9 10 3.2" />
        </svg>
    );
}

interface FilterMenuProps {
    label: string;
    /** First item, which clears the choice: « Toutes les couleurs ». */
    allLabel: string;
    options: FrameOption[];
    value: number | null;
    onChange: (value: number | null) => void;
    withSwatches?: boolean;
}

/** A pill opening a list of one-choice values, closed by a choice, a click elsewhere or Escape. */
export function FilterMenu({ label, allLabel, options, value, onChange, withSwatches = false }: FilterMenuProps) {
    const [open, setOpen] = useState(false);
    const root = useRef<HTMLDivElement>(null);
    const current = options.find((option) => option.id === value);

    useEffect(() => {
        if (!open) {
            return;
        }

        const onPointerDown = (event: PointerEvent) => {
            if (!root.current?.contains(event.target as Node)) {
                setOpen(false);
            }
        };
        const onKeyDown = (event: KeyboardEvent) => event.key === 'Escape' && setOpen(false);

        window.addEventListener('pointerdown', onPointerDown);
        window.addEventListener('keydown', onKeyDown);

        return () => {
            window.removeEventListener('pointerdown', onPointerDown);
            window.removeEventListener('keydown', onKeyDown);
        };
    }, [open]);

    const choose = (id: number | null) => {
        onChange(id);
        setOpen(false);
    };

    return (
        <div ref={root} className="relative">
            <button
                type="button"
                aria-haspopup="menu"
                aria-expanded={open}
                onClick={() => setOpen(!open)}
                className={`inline-flex cursor-pointer items-center gap-2 rounded-full border py-[7px] pr-3 pl-3.5 text-[13px] whitespace-nowrap transition-colors ${
                    current ? 'border-ink bg-ink text-cream' : open ? 'border-ink text-ink' : 'border-ink/16 text-ink hover:border-ink/40'
                }`}
            >
                {current && withSwatches && <Swatch hex={current.hex} size={16} />}
                {current?.label ?? label}
                <svg width="11" height="11" viewBox="0 0 16 16" fill="none" stroke="currentColor" strokeWidth="1.6" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true" className={`transition-transform ${open ? 'rotate-180' : ''}`}>
                    <path d="m4 6 4 4 4-4" />
                </svg>
            </button>

            {open && (
                <div role="menu" aria-label={label} className="absolute top-[calc(100%+6px)] left-0 z-30 flex max-h-[60vh] min-w-[220px] flex-col overflow-y-auto rounded-md border border-line bg-cream p-1.5 shadow-[0_14px_36px_rgba(20,18,15,0.16)]">
                    {[{ id: null, label: allLabel, hex: undefined }, ...options].map((option) => (
                        <button
                            key={option.id ?? 'all'}
                            type="button"
                            role="menuitemradio"
                            aria-checked={option.id === value}
                            onClick={() => choose(option.id)}
                            className={`flex w-full cursor-pointer items-center gap-2.5 rounded px-2.5 py-2 text-left text-[13px] whitespace-nowrap hover:bg-ink/5 ${option.id === value ? 'font-medium' : ''}`}
                        >
                            {withSwatches && option.id !== null && <Swatch hex={option.hex} size={16} />}
                            <span className="flex-1">{option.label}</span>
                            <CheckIcon visible={option.id === value} />
                        </button>
                    ))}
                </div>
            )}
        </div>
    );
}

interface FilterSheetProps {
    open: boolean;
    onClose: () => void;
    options: FrameOptions;
    filters: FrameFilters;
    onChange: (filters: FrameFilters) => void;
    /** Frames left with these filters, for the closing button. */
    count: number;
}

/** The filters on a phone: a sheet rising from the bottom, every list laid out at once. */
export function FilterSheet({ open, onClose, options, filters, onChange, count }: FilterSheetProps) {
    useEffect(() => {
        if (!open) {
            return;
        }

        const onKeyDown = (event: KeyboardEvent) => event.key === 'Escape' && onClose();
        window.addEventListener('keydown', onKeyDown);

        return () => window.removeEventListener('keydown', onKeyDown);
    }, [open, onClose]);

    const toggle = (key: 'color' | 'theme', id: number) => onChange({ ...filters, [key]: filters[key] === id ? null : id });
    const sectionLabel = 'text-[11px] tracking-[0.16em] text-muted uppercase';

    return (
        <>
            <div
                aria-hidden="true"
                onClick={onClose}
                className={`fixed inset-0 z-40 bg-shade/40 transition-opacity duration-250 ${open ? 'opacity-100' : 'pointer-events-none opacity-0'}`}
            />
            <div
                role="dialog"
                aria-modal="true"
                aria-label="Filtres"
                inert={!open}
                className={`fixed inset-x-0 bottom-0 z-50 flex max-h-[88vh] flex-col gap-[22px] overflow-y-auto rounded-t-[14px] bg-surface px-[18px] pt-5 pb-[calc(20px+env(safe-area-inset-bottom))] transition-transform duration-300 ease-[cubic-bezier(.2,.8,.2,1)] ${
                    open ? 'translate-y-0' : 'invisible translate-y-[104%]'
                }`}
            >
                <div className="flex items-center justify-between gap-3">
                    <span className="font-serif text-[26px] leading-tight">Filtres</span>
                    <button type="button" aria-label="Fermer" onClick={onClose} className="flex size-9 cursor-pointer items-center justify-center rounded-full border border-ink/14">
                        <svg width="12" height="12" viewBox="0 0 14 14" fill="none" stroke="currentColor" strokeWidth="1.5" strokeLinecap="round" aria-hidden="true">
                            <path d="M2.5 2.5l9 9m0-9l-9 9" />
                        </svg>
                    </button>
                </div>

                {options.categories.length > 0 && (
                    <div className="flex flex-col gap-2.5">
                        <span className={sectionLabel}>Événement</span>
                        <div className="flex flex-wrap gap-1.5">
                            <button type="button" aria-pressed={filters.category === null} onClick={() => onChange({ ...filters, category: null })} className={pillClass(filters.category === null)}>
                                Tous les événements
                            </button>
                            {options.categories.map((option) => (
                                <button key={option.id} type="button" aria-pressed={filters.category === option.id} onClick={() => onChange({ ...filters, category: option.id })} className={pillClass(filters.category === option.id)}>
                                    {option.label}
                                </button>
                            ))}
                        </div>
                    </div>
                )}

                {options.colors.length > 0 && (
                    <div className="flex flex-col gap-2.5">
                        <span className={sectionLabel}>Couleurs</span>
                        <div className="flex flex-wrap gap-2.5">
                            {options.colors.map((option) => (
                                <button
                                    key={option.id}
                                    type="button"
                                    aria-label={option.label}
                                    title={option.label}
                                    aria-pressed={filters.color === option.id}
                                    onClick={() => toggle('color', option.id)}
                                    className={`cursor-pointer rounded-full ${filters.color === option.id ? 'shadow-[0_0_0_2px_var(--color-surface),0_0_0_3.5px_var(--color-ink)]' : ''}`}
                                >
                                    <Swatch hex={option.hex} size={30} />
                                </button>
                            ))}
                        </div>
                    </div>
                )}

                {options.themes.length > 0 && (
                    <div className="flex flex-col gap-2.5">
                        <span className={sectionLabel}>Ambiance</span>
                        <div className="flex flex-wrap gap-1.5">
                            {options.themes.map((option) => (
                                <button key={option.id} type="button" aria-pressed={filters.theme === option.id} onClick={() => toggle('theme', option.id)} className={pillClass(filters.theme === option.id)}>
                                    {option.label}
                                </button>
                            ))}
                        </div>
                    </div>
                )}

                <div className="flex items-center gap-3 pt-1">
                    <button type="button" onClick={() => onChange(NO_FILTERS)} className="cursor-pointer text-sm text-muted">
                        Réinitialiser
                    </button>
                    <div className="flex-1" />
                    <button type="button" onClick={onClose} className="cursor-pointer rounded-full bg-ink px-6 py-3.5 text-[15px] text-cream">
                        Voir {count} {count > 1 ? 'cadres' : 'cadre'}
                    </button>
                </div>
            </div>
        </>
    );
}
