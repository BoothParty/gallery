import type PhotoSwipe from 'photoswipe';
import PhotoSwipeLightbox from 'photoswipe/lightbox';
import 'photoswipe/style.css';
import { useCallback, useEffect, useRef, useState, type ReactNode } from 'react';
import { createPortal } from 'react-dom';

import { ORIENTATION_NAMES, VARIANT_LABELS, VariantIcon, shownVariant, type CatalogFrame, type FrameOrientation, type FrameVariant } from '@/components/party/frame-preview';

/** From this width both versions stand side by side; below, one at a time with a toggle. */
const WIDE = 768;

const padding = ({ x }: { x: number }) => (x >= WIDE ? { top: 64, bottom: 124, left: 72, right: 72 } : { top: 60, bottom: 178, left: 12, right: 12 });

/** The room a slide takes: the whole screen but the bars. */
function stageSize() {
    const pad = padding({ x: window.innerWidth });

    return { width: Math.max(200, window.innerWidth - pad.left - pad.right), height: Math.max(200, window.innerHeight - pad.top - pad.bottom) };
}

const escape = (text: string) => text.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');

function variantIconHtml(variant: FrameVariant): string {
    const cells = variant === 'x4' ? 4 : 1;

    return `<span aria-hidden="true" class="inline-grid h-3 w-[9px] shrink-0 gap-[1.5px] rounded-[2px] border-[1.3px] border-current p-[1.5px] ${cells === 4 ? 'grid-cols-2' : 'grid-cols-1'}">${'<span class="block rounded-[0.5px] bg-current opacity-55"></span>'.repeat(cells)}</span>`;
}

/**
 * A slide: both versions side by side on a wide screen, the one shown in
 * front; only the one shown on a phone. A version the frame does not come
 * in leaves an empty cell saying so.
 */
function slideHtml(frame: CatalogFrame, shown: FrameVariant): string {
    const wide = window.innerWidth >= WIDE;
    const stage = stageSize();
    const ratio = frame.width / frame.height;
    const cellWidth = wide ? Math.min(460, (stage.width - 28) / 2 - 24) : Math.min(420, stage.width - 24);
    const cellHeight = Math.max(160, stage.height - 64);
    const width = Math.round(Math.min(cellWidth, cellHeight * ratio));
    const height = Math.round(width / ratio);

    const cells = (['x1', 'x4'] as const)
        .filter((variant) => wide || variant === shown)
        .map((variant) => {
            const images = frame.variants[variant];
            const active = variant === shown;
            const label = `<span class="inline-flex items-center gap-2 text-xs tracking-[0.14em] uppercase ${active ? 'text-cream' : 'text-cream/50'}">${variantIconHtml(variant)}${VARIANT_LABELS[variant]}</span>`;

            if (images === null) {
                const other = VARIANT_LABELS[variant === 'x1' ? 'x4' : 'x1'];

                return `<div data-viewer-variant="${variant}" class="flex flex-col items-center gap-3.5 p-3">${label}<div class="flex items-center justify-center rounded-[3px] border border-dashed border-cream/22 p-5 text-center text-[13px] leading-normal text-cream/55" style="width:${width}px;height:${height}px">Ce modèle n'existe qu'en ${other}</div></div>`;
            }

            return `<button type="button" data-viewer-variant="${variant}" aria-pressed="${active}" class="flex cursor-pointer flex-col items-center gap-3.5 rounded-md p-3 transition-colors ${active && wide ? 'bg-cream/6' : ''}">${label}<img src="${images.preview}" alt="${escape(`${frame.name}, version ${VARIANT_LABELS[variant]}`)}" width="${width}" height="${height}" decoding="async" class="block rounded-[2px] shadow-[0_10px_28px_rgba(0,0,0,0.35)]" style="width:${width}px;height:${height}px"></button>`;
        })
        .join('');

    return `<div data-viewer-stage class="flex items-center justify-center gap-7 text-cream ${wide ? 'flex-row' : 'flex-col'}" style="width:${stage.width}px;height:${stage.height}px">${cells}</div>`;
}

/**
 * PhotoSwipe ignores a close asked during its opening fade, and is left
 * stuck open: the close waits for the fade to end.
 */
function closeViewer(pswp: PhotoSwipe | undefined) {
    if (pswp?.opener.isOpening) {
        pswp.on('openingAnimationEnd', () => pswp.close());
    } else {
        pswp?.close();
    }
}

interface FrameViewerOptions {
    /** The frames the viewer goes through, in the order of the page. */
    frames: CatalogFrame[];
    /** The version shown first, the one the cards show. */
    variant: FrameVariant;
    /** The orientation of the client's booth, for frames the studio adapts. */
    orientation: FrameOrientation;
    /** What the client can do with the frame shown, beside its name. */
    actions?: (frame: CatalogFrame) => ReactNode;
}

/**
 * A frame seen large, in PhotoSwipe: its two versions, its name, and how the
 * studio adapts it when it was made for the other orientation. Arrows, swipes
 * and the keyboard go through the frames the page shows; a click beside the
 * frames, or Escape, closes. No zoom: the frame fits the screen.
 *
 * Returns the functions opening a frame and closing the viewer, and the
 * parts React renders inside it.
 */
export function useFrameViewer({ frames, variant, orientation, actions }: FrameViewerOptions): {
    open: (id: string) => void;
    close: () => void;
    viewer: ReactNode;
} {
    const lightbox = useRef<PhotoSwipeLightbox | null>(null);
    const framesRef = useRef(frames);
    const shownRef = useRef<FrameVariant>(variant);
    const [current, setCurrent] = useState<CatalogFrame | null>(null);
    const [shown, setShown] = useState<FrameVariant>(variant);
    const [infoElement, setInfoElement] = useState<HTMLElement | null>(null);
    const [toggleElement, setToggleElement] = useState<HTMLElement | null>(null);

    framesRef.current = frames;

    const show = useCallback((next: FrameVariant) => {
        const pswp = lightbox.current?.pswp;
        shownRef.current = next;
        setShown(next);

        if (pswp) {
            const count = pswp.getNumItems();
            new Set([pswp.currIndex, (pswp.currIndex + 1) % count, (pswp.currIndex - 1 + count) % count]).forEach((index) => pswp.refreshSlideContent(index));
        }
    }, []);

    useEffect(() => {
        const frameAt = (pswp: PhotoSwipe) => (pswp.currSlide?.data.frame as CatalogFrame | undefined) ?? null;
        let resizeTimer: ReturnType<typeof setTimeout> | undefined;

        const box = new PhotoSwipeLightbox({
            pswpModule: () => import('photoswipe'),
            bgOpacity: 1,
            paddingFn: padding,
            zoom: false,
            initialZoomLevel: 1,
            secondaryZoomLevel: 1,
            maxZoomLevel: 1,
            showHideAnimationType: 'fade',
            // Clicks inside a slide are told apart below.
            tapAction: () => {},
            bgClickAction: 'close',
        });

        box.addFilter('itemData', (item) => {
            const frame = item.frame as CatalogFrame | undefined;

            return { ...item, ...stageSize(), html: frame ? slideHtml(frame, shownVariant(frame, shownRef.current)) : '' };
        });

        box.on('change', () => setCurrent(frameAt(box.pswp!)));
        box.on('resize', () => {
            clearTimeout(resizeTimer);
            resizeTimer = setTimeout(() => show(shownRef.current), 120);
        });
        // PhotoSwipe listens to the keyboard once its opening fade is over.
        box.on('openingAnimationEnd', () => box.pswp?.element?.setAttribute('data-viewer-ready', ''));
        box.on('destroy', () => {
            setCurrent(null);
            setInfoElement(null);
            setToggleElement(null);
        });

        box.on('uiRegister', () => {
            const pswp = box.pswp!;

            // A click on the version behind brings it to the front; a click beside the frames closes.
            pswp.scrollWrap?.addEventListener('click', (event) => {
                const target = event.target as HTMLElement;

                if (!target.closest('[data-viewer-stage]')) {
                    return;
                }

                const cell = target.closest<HTMLElement>('[data-viewer-variant]');

                if (cell === null) {
                    closeViewer(pswp);
                } else if (cell.tagName === 'BUTTON') {
                    show(cell.dataset.viewerVariant as FrameVariant);
                }
            });

            pswp.ui?.registerElement({ name: 'frame-variant', order: 9, tagName: 'div', onInit: setToggleElement });
            pswp.ui?.registerElement({
                name: 'frame-info',
                appendTo: 'root',
                order: 20,
                tagName: 'div',
                onInit: (element) => {
                    element.className =
                        'absolute inset-x-0 bottom-0 z-12 border-t border-cream/10 bg-shade px-4 pt-3.5 pb-[calc(18px+env(safe-area-inset-bottom))] text-cream md:px-7 md:pt-[18px] md:pb-[22px]';
                    setInfoElement(element);
                },
            });
        });

        box.init();
        lightbox.current = box;

        return () => {
            clearTimeout(resizeTimer);
            box.destroy();
            lightbox.current = null;
        };
    }, [show]);

    const open = useCallback(
        (id: string) => {
            const index = framesRef.current.findIndex((frame) => frame.id === id);

            if (index === -1 || lightbox.current === null) {
                return;
            }

            shownRef.current = variant;
            setShown(variant);
            // Each slide keeps its frame as the viewer opened it: one the filters drop meanwhile,
            // such as a heart taken back under « Favoris », still shows until the viewer closes.
            lightbox.current.loadAndOpen(
                index,
                framesRef.current.map((frame) => ({ frame })),
            );
        },
        [variant],
    );

    const close = useCallback(() => closeViewer(lightbox.current?.pswp), []);

    const frameShown = current ? shownVariant(current, shown) : shown;
    const hasBoth = current !== null && current.variants.x1 !== null && current.variants.x4 !== null;
    const viewer = current && (
        <>
            {infoElement &&
                createPortal(
                    <div data-frame-viewer={current.id} className="mx-auto flex max-w-[1100px] flex-wrap items-center justify-between gap-x-7 gap-y-4">
                        <div className="min-w-0">
                            <span className="block font-serif text-[clamp(26px,3.4vw,34px)] leading-[1.05]">{current.name}</span>
                            {current.orientation !== orientation && (
                                <span className="mt-1.5 block text-[13px] text-cream/60">
                                    Modèle {ORIENTATION_NAMES[current.orientation]}, adapté au format {ORIENTATION_NAMES[orientation]} de votre borne
                                </span>
                            )}
                        </div>
                        {actions && <div className="flex flex-wrap items-center gap-2">{actions(current)}</div>}
                    </div>,
                    infoElement,
                )}
            {toggleElement &&
                createPortal(
                    <button
                        type="button"
                        disabled={!hasBoth}
                        aria-label={hasBoth ? `Voir la version ${VARIANT_LABELS[frameShown === 'x1' ? 'x4' : 'x1']}` : 'Une seule version pour ce modèle'}
                        onClick={() => show(frameShown === 'x1' ? 'x4' : 'x1')}
                        className="mx-1.5 mt-3.5 inline-flex h-8 cursor-pointer items-center gap-2 rounded-full border border-cream/30 px-3.5 text-xs tracking-[0.1em] whitespace-nowrap text-cream uppercase disabled:cursor-default disabled:opacity-40 md:hidden"
                    >
                        <VariantIcon variant={frameShown} />
                        {VARIANT_LABELS[frameShown]}
                    </button>,
                    toggleElement,
                )}
        </>
    );

    return { open, close, viewer };
}
