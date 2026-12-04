import { VARIANT_LABELS, VariantIcon, type FrameVariant } from '@/components/party/frame-preview';

interface FramesStickyBarProps {
    count: number;
    variant: FrameVariant;
    onVariantChange: (variant: FrameVariant) => void;
}

/**
 * The bar that follows the client down the catalogue: how many frames, and
 * which version the previews show. The filters and favourites join it later.
 */
export default function FramesStickyBar({ count, variant, onVariantChange }: FramesStickyBarProps) {
    return (
        <div className="sticky top-0 z-20 border-b border-line bg-surface/90 backdrop-blur-md">
            <div className="mx-auto flex max-w-[1440px] items-center justify-between gap-4 px-4 py-3 sm:px-8 lg:px-12">
                <div className="flex min-w-0 items-baseline gap-2">
                    <span data-frames-count className="font-serif text-xl">
                        {count}
                    </span>
                    <span className="text-xs tracking-[0.14em] text-muted uppercase">{count > 1 ? 'cadres' : 'cadre'}</span>
                </div>

                <div className="flex items-center gap-2">
                    <span className="hidden text-[11px] tracking-[0.14em] text-muted uppercase sm:inline">Aperçu</span>
                    <div role="group" aria-label="Photos par tirage" className="flex gap-0.5 rounded-full bg-ink/7 p-[3px]">
                        {(['x1', 'x4'] as const).map((option) => (
                            <button
                                key={option}
                                type="button"
                                aria-pressed={variant === option}
                                onClick={() => onVariantChange(option)}
                                className={`inline-flex items-center gap-1.5 rounded-full px-3 py-1.5 text-[13px] whitespace-nowrap transition-colors ${
                                    variant === option ? 'bg-cream text-ink shadow-[0_1px_3px_rgba(23,21,18,0.12)]' : 'text-body hover:text-ink'
                                }`}
                            >
                                <VariantIcon variant={option} />
                                {VARIANT_LABELS[option]}
                            </button>
                        ))}
                    </div>
                </div>
            </div>
        </div>
    );
}
