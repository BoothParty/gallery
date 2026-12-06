export type FrameOrientation = 'portrait' | 'landscape';

export type FrameVariant = 'x1' | 'x4';

/** A variant merged on the server (background, sample photo, overlay): a small image for the grid, a large one for the viewer. */
export interface FrameImages {
    thumbnail: string;
    preview: string;
}

export interface CatalogFrame {
    id: string;
    name: string;
    orientation: FrameOrientation;
    width: number;
    height: number;
    /** Ids of the events, colours and themes of the frame, each in the order of its list. */
    categories: number[];
    colors: number[];
    themes: number[];
    /** Null for a variant the frame does not come in. */
    variants: Record<FrameVariant, FrameImages | null>;
}

export const ORIENTATION_NAMES: Record<FrameOrientation, string> = { portrait: 'portrait', landscape: 'paysage' };

export const VARIANT_LABELS: Record<FrameVariant, string> = { x1: '1 photo', x4: '4 photos' };

/** The variant asked for when the frame has it, the other one otherwise. */
export function shownVariant(frame: CatalogFrame, variant: FrameVariant): FrameVariant {
    if (frame.variants[variant] !== null) {
        return variant;
    }

    return variant === 'x1' ? 'x4' : 'x1';
}

interface FramePreviewProps {
    frame: CatalogFrame;
    variant: FrameVariant;
    /** Longest side, in CSS pixels. */
    edge: number;
}

/** A frame as it will print, with the sample photo, at the frame's ratio. */
export default function FramePreview({ frame, variant, edge }: FramePreviewProps) {
    const shown = shownVariant(frame, variant);
    const images = frame.variants[shown];
    const size = frame.orientation === 'landscape' ? { width: edge } : { height: edge };

    if (images === null) {
        return null;
    }

    return (
        <div
            data-frame-preview={shown}
            className="relative max-w-full shrink-0 overflow-hidden rounded-[2px] bg-cream shadow-[0_1px_2px_rgba(23,21,18,0.12),0_10px_28px_rgba(23,21,18,0.12)]"
            style={{ aspectRatio: `${frame.width} / ${frame.height}`, ...size }}
        >
            <img
                src={images.thumbnail}
                alt={`${frame.name}, version ${VARIANT_LABELS[shown]}`}
                loading="lazy"
                decoding="async"
                className="absolute inset-0 size-full object-cover"
            />
        </div>
    );
}

/** The « 1 photo / 4 photos » pictogram: a print with one or four cells. */
export function VariantIcon({ variant }: { variant: FrameVariant }) {
    const cells = variant === 'x4' ? 4 : 1;

    return (
        <span
            aria-hidden="true"
            className={`inline-grid h-3 w-[9px] shrink-0 gap-[1.5px] rounded-[2px] border-[1.3px] border-current p-[1.5px] ${cells === 4 ? 'grid-cols-2' : 'grid-cols-1'}`}
        >
            {Array.from({ length: cells }, (_, index) => (
                <span key={index} className="block rounded-[0.5px] bg-current opacity-55" />
            ))}
        </span>
    );
}

/** The heart of favourites, filled once the frame is one. */
export function HeartIcon({ filled, size = 16 }: { filled: boolean; size?: number }) {
    return (
        <svg width={size} height={size} viewBox="0 0 24 24" fill={filled ? 'currentColor' : 'none'} stroke="currentColor" strokeWidth="1.8" strokeLinejoin="round" aria-hidden="true">
            <path d="M12 20.5s-7.5-4.6-7.5-10.2A4.3 4.3 0 0 1 12 7.6a4.3 4.3 0 0 1 7.5 2.7c0 5.6-7.5 10.2-7.5 10.2z" />
        </svg>
    );
}
