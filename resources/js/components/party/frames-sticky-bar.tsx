import {
    FilterMenu,
    FilterSheet,
    NO_FILTERS,
    activeFilterCount,
    pillClass,
    type FrameFilters,
    type FrameOptions,
} from '@/components/party/frame-filters';
import { HeartIcon, VARIANT_LABELS, VariantIcon, type FrameVariant } from '@/components/party/frame-preview';

interface FramesStickyBarProps {
    /** Frames left once filtered. */
    count: number;
    variant: FrameVariant;
    onVariantChange: (variant: FrameVariant) => void;
    options: FrameOptions;
    filters: FrameFilters;
    onFiltersChange: (filters: FrameFilters) => void;
    /** How many of the frames shown the client hearted. */
    favoriteCount: number;
    /** The phone's filter sheet, which the page hides its floating bar behind. */
    sheetOpen: boolean;
    onSheetOpenChange: (open: boolean) => void;
}

function VariantToggle({ variant, onChange, compact }: { variant: FrameVariant; onChange: (variant: FrameVariant) => void; compact: boolean }) {
    return (
        <div role="group" aria-label="Photos par tirage" className="flex gap-0.5 rounded-full bg-ink/7 p-[3px]">
            {(['x1', 'x4'] as const).map((option) => (
                <button
                    key={option}
                    type="button"
                    aria-pressed={variant === option}
                    aria-label={compact ? VARIANT_LABELS[option] : undefined}
                    onClick={() => onChange(option)}
                    className={`inline-flex cursor-pointer items-center rounded-full whitespace-nowrap transition-colors ${compact ? 'gap-1 px-2.5 py-1.5 text-xs' : 'gap-1.5 px-3 py-1.5 text-[13px]'} ${
                        variant === option ? 'bg-cream text-ink shadow-[0_1px_3px_rgba(23,21,18,0.12)]' : 'text-body hover:text-ink'
                    }`}
                >
                    <VariantIcon variant={option} />
                    {compact ? option.slice(1) : VARIANT_LABELS[option]}
                </button>
            ))}
        </div>
    );
}

/**
 * The bar that follows the client down the catalogue: the filters, how many
 * frames are left, and which version the previews show. On a phone the
 * filters move to a sheet behind a « Filtres » button.
 */
export default function FramesStickyBar({
    count,
    variant,
    onVariantChange,
    options,
    filters,
    onFiltersChange,
    favoriteCount,
    sheetOpen,
    onSheetOpenChange: setSheetOpen,
}: FramesStickyBarProps) {
    const favoritesLabel = favoriteCount > 0 ? `Favoris (${favoriteCount})` : 'Favoris';
    const toggleFavorites = () => onFiltersChange({ ...filters, favorites: !filters.favorites });
    const activeCount = activeFilterCount(filters);
    const noun = count > 1 ? 'cadres' : 'cadre';

    return (
        <>
            <div className="sticky top-0 z-20 border-b border-line bg-surface/93 backdrop-blur-md">
                <div className="flex items-center gap-2 px-3.5 py-2.5 md:hidden">
                    <button
                        type="button"
                        onClick={() => setSheetOpen(true)}
                        className="inline-flex cursor-pointer items-center gap-1.5 rounded-full border border-ink/18 px-3 py-2 text-[13px] whitespace-nowrap"
                    >
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" aria-hidden="true">
                            <path d="M4 6h16M7 12h10M10 18h4" />
                        </svg>
                        Filtres
                        {activeCount > 0 && (
                            <span data-filters-badge className="inline-flex h-[18px] min-w-[18px] items-center justify-center rounded-full bg-ink px-[5px] text-[11px] text-cream">
                                {activeCount}
                            </span>
                        )}
                    </button>
                    <span data-frames-count-compact className="min-w-0 flex-1 truncate text-xs text-muted">
                        {count} {noun}
                    </span>
                    <button
                        type="button"
                        aria-pressed={filters.favorites}
                        aria-label={favoritesLabel}
                        onClick={toggleFavorites}
                        className={`flex size-[34px] shrink-0 cursor-pointer items-center justify-center rounded-full border ${
                            filters.favorites ? 'border-ink bg-ink text-cream' : 'border-ink/18 text-ink'
                        }`}
                    >
                        <HeartIcon filled={filters.favorites} size={15} />
                    </button>
                    <VariantToggle variant={variant} onChange={onVariantChange} compact />
                </div>

                <div data-frames-filters className="mx-auto hidden max-w-[1440px] flex-col gap-2.5 px-8 py-3 md:flex lg:px-12">
                    <div className="flex flex-wrap items-center gap-x-3.5 gap-y-2.5">
                        <div className="flex min-w-0 flex-[1_1_380px] gap-1.5 overflow-x-auto p-px [scrollbar-width:none]">
                            <button type="button" aria-pressed={filters.category === null} onClick={() => onFiltersChange({ ...filters, category: null })} className={pillClass(filters.category === null)}>
                                Tous les événements
                            </button>
                            {options.categories.map((option) => (
                                <button
                                    key={option.id}
                                    type="button"
                                    aria-pressed={filters.category === option.id}
                                    onClick={() => onFiltersChange({ ...filters, category: option.id })}
                                    className={pillClass(filters.category === option.id)}
                                >
                                    {option.label}
                                </button>
                            ))}
                        </div>
                        <div className="flex items-center gap-2">
                            <span className="text-[11px] tracking-[0.14em] text-muted uppercase">Aperçu</span>
                            <VariantToggle variant={variant} onChange={onVariantChange} compact={false} />
                        </div>
                    </div>

                    <div className="flex items-center gap-2 text-[13px]">
                        {options.colors.length > 0 && (
                            <FilterMenu
                                label="Couleur"
                                allLabel="Toutes les couleurs"
                                options={options.colors}
                                value={filters.color}
                                onChange={(color) => onFiltersChange({ ...filters, color })}
                                withSwatches
                            />
                        )}
                        {options.themes.length > 0 && (
                            <FilterMenu
                                label="Ambiance"
                                allLabel="Toutes les ambiances"
                                options={options.themes}
                                value={filters.theme}
                                onChange={(theme) => onFiltersChange({ ...filters, theme })}
                            />
                        )}
                        <button
                            type="button"
                            aria-pressed={filters.favorites}
                            onClick={toggleFavorites}
                            className={`inline-flex cursor-pointer items-center gap-[7px] rounded-full border px-3.5 py-[7px] whitespace-nowrap transition-colors ${
                                filters.favorites ? 'border-ink bg-ink text-cream' : 'border-ink/16 text-ink hover:border-ink/40'
                            }`}
                        >
                            <HeartIcon filled={filters.favorites} size={13} />
                            {favoritesLabel}
                        </button>
                        <div className="flex-1" />
                        {activeCount > 0 && (
                            <button type="button" onClick={() => onFiltersChange(NO_FILTERS)} className="cursor-pointer text-xs text-muted hover:text-ink">
                                Réinitialiser
                            </button>
                        )}
                        <span className="flex items-baseline gap-1.5">
                            <span data-frames-count className="font-serif text-xl">
                                {count}
                            </span>
                            <span className="tracking-[0.14em] text-muted uppercase">{noun}</span>
                        </span>
                    </div>
                </div>
            </div>

            <FilterSheet
                open={sheetOpen}
                onClose={() => setSheetOpen(false)}
                options={options}
                filters={filters}
                onChange={onFiltersChange}
                count={count}
            />
        </>
    );
}
