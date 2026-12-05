export type FrameOrientation = 'portrait' | 'landscape';

export type FrameVariant = 'x1' | 'x4';

/** What a variant shows: its background, then its overlay without background, laid over the sample photo. */
export interface FrameLayers {
    background: string;
    overlay: string | null;
}

export interface CatalogFrame {
    id: string;
    name: string;
    orientation: FrameOrientation;
    width: number;
    height: number;
    /** Ids of the events the frame suits. */
    categories: number[];
    color: number | null;
    theme: number | null;
    /** Null for a variant the frame does not come in. */
    variants: Record<FrameVariant, FrameLayers | null>;
}

/** Stand-ins for the guests' photos, by orientation and variant: transparent images the size of the frame. */
export type SamplePhotos = Record<FrameOrientation, Record<FrameVariant, string>>;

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
    samplePhotos: SamplePhotos;
    /** Longest side, in CSS pixels. */
    edge: number;
}

/**
 * A frame as it will print: its background, the sample photo, then its
 * overlay, stacked at the frame's ratio. Nothing is merged on the server, so
 * a change of layer or sample photo shows at once.
 */
export default function FramePreview({ frame, variant, samplePhotos, edge }: FramePreviewProps) {
    const shown = shownVariant(frame, variant);
    const layers = frame.variants[shown];
    const size = frame.orientation === 'landscape' ? { width: edge } : { height: edge };

    if (layers === null) {
        return null;
    }

    return (
        <div
            data-frame-preview={shown}
            className="relative max-w-full shrink-0 overflow-hidden rounded-[2px] bg-cream shadow-[0_1px_2px_rgba(23,21,18,0.12),0_10px_28px_rgba(23,21,18,0.12)]"
            style={{ aspectRatio: `${frame.width} / ${frame.height}`, ...size }}
        >
            <img
                src={layers.background}
                alt={`${frame.name}, version ${VARIANT_LABELS[shown]}`}
                loading="lazy"
                decoding="async"
                className="absolute inset-0 size-full object-cover"
            />
            <img src={samplePhotos[frame.orientation][shown]} alt="" loading="lazy" decoding="async" className="absolute inset-0 size-full object-cover" />
            {layers.overlay && (
                <img src={layers.overlay} alt="" loading="lazy" decoding="async" className="absolute inset-0 size-full object-cover" />
            )}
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
