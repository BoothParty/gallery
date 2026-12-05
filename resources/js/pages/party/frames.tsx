import { Head } from '@inertiajs/react';
import { useMemo, useState } from 'react';

import { NO_FILTERS, matchesFilters, usedOptions, type FrameFilters, type FrameOptions } from '@/components/party/frame-filters';
import FramePreview, { ORIENTATION_NAMES, type CatalogFrame, type FrameOrientation, type FrameVariant } from '@/components/party/frame-preview';
import { useFrameViewer } from '@/components/party/frame-viewer';
import FramesStickyBar from '@/components/party/frames-sticky-bar';
import GalleryNotice from '@/components/party/gallery-notice';
import PartyLayout from '@/layouts/party-layout';

interface Props {
    link: { orientation: FrameOrientation };
    frames: CatalogFrame[];
    options: FrameOptions;
}

/** Previews fill a 316 px tall cell: portrait frames by their height, landscape ones by their width. */
const TILE_EDGE: Record<FrameOrientation, number> = { portrait: 262, landscape: 232 };

function FrameGrid({ frames, variant, onOpen }: { frames: CatalogFrame[]; variant: FrameVariant; onOpen: (id: string) => void }) {
    return (
        <div className="grid grid-cols-[repeat(auto-fill,minmax(min(100%,250px),1fr))] gap-x-3 gap-y-[clamp(22px,3vw,36px)] sm:gap-x-5">
            {frames.map((frame) => (
                <article key={frame.id} data-frame={frame.id} className="flex flex-col gap-3">
                    <button
                        type="button"
                        onClick={() => onOpen(frame.id)}
                        aria-label={`Voir ${frame.name} en grand`}
                        className="flex h-[316px] cursor-zoom-in items-center justify-center rounded-[3px] bg-placeholder px-3"
                    >
                        <FramePreview frame={frame} variant={variant} edge={TILE_EDGE[frame.orientation]} />
                    </button>
                    <h2 className="px-0.5 font-serif text-[22px] leading-tight">{frame.name}</h2>
                </article>
            ))}
        </div>
    );
}

export default function Frames({ link, frames, options }: Props) {
    const [variant, setVariant] = useState<FrameVariant>('x1');
    const [filters, setFilters] = useState<FrameFilters>(NO_FILTERS);
    const offered = useMemo(() => usedOptions(options, frames), [options, frames]);
    const shown = frames.filter((frame) => matchesFilters(frame, filters));
    const fitting = shown.filter((frame) => frame.orientation === link.orientation);
    const adaptable = shown.filter((frame) => frame.orientation !== link.orientation);
    const otherOrientation: FrameOrientation = link.orientation === 'portrait' ? 'landscape' : 'portrait';
    const { open, viewer } = useFrameViewer({ frames: [...fitting, ...adaptable], variant, orientation: link.orientation });

    return (
        <PartyLayout>
            <Head title="Le cadre de vos photos" />

            <div className="relative flex flex-col items-center gap-4.5 border-b border-line px-5 pt-17 pb-9.5 text-center sm:px-10 sm:pt-24 lg:px-16 lg:pt-32 lg:pb-16">
                <h1 className="max-w-[18ch] font-serif text-[clamp(38px,8vw,84px)] leading-[0.98] tracking-[-0.015em] text-pretty">
                    Le cadre de vos photos
                </h1>
                <p className="max-w-[56ch] text-[15px] leading-relaxed text-body text-pretty">
                    Pas de choix à faire entre une et quatre photos : ce sont vos invités qui choisissent sur la borne, au moment de
                    la photo. Le studio personnalise ensuite le cadre avec vos prénoms, la date et vos couleurs.
                </p>
            </div>

            {frames.length > 0 && (
                <FramesStickyBar
                    count={shown.length}
                    variant={variant}
                    onVariantChange={setVariant}
                    options={offered}
                    filters={filters}
                    onFiltersChange={setFilters}
                />
            )}

            <main className="mx-auto flex w-full max-w-[1440px] grow flex-col gap-[clamp(16px,2.4vw,26px)] px-4 pt-[clamp(18px,3vw,34px)] pb-[clamp(48px,6vw,88px)] sm:px-8 lg:px-12">
                {frames.length === 0 ? (
                    <GalleryNotice heading="Les cadres arrivent bientôt">
                        Le studio prépare encore ses modèles. Revenez sur cette page un peu plus tard.
                    </GalleryNotice>
                ) : shown.length === 0 ? (
                    <GalleryNotice
                        heading="Aucun cadre pour ces filtres"
                        action={
                            <button
                                type="button"
                                onClick={() => setFilters(NO_FILTERS)}
                                className="cursor-pointer rounded-full border border-ink/22 px-[22px] py-3 text-sm transition-colors hover:border-ink"
                            >
                                Voir tous les cadres
                            </button>
                        }
                    >
                        Essayez un autre événement ou une autre couleur : le studio peut aussi adapter un modèle à vos teintes.
                    </GalleryNotice>
                ) : (
                    <>
                        {fitting.length > 0 && <FrameGrid frames={fitting} variant={variant} onOpen={open} />}

                        {adaptable.length > 0 && (
                            <section data-frames-adaptable className="flex flex-col gap-[clamp(16px,2.4vw,26px)]">
                                <div className={`flex flex-col gap-1.5 ${fitting.length > 0 ? 'mt-2 border-t border-line pt-[clamp(20px,3vw,36px)]' : ''}`}>
                                    <h2 className="font-serif text-[clamp(24px,3vw,32px)] leading-tight">Aussi adaptables à votre borne</h2>
                                    <p className="max-w-[60ch] text-sm leading-relaxed text-body text-pretty">
                                        Ces modèles ont été créés au format {ORIENTATION_NAMES[otherOrientation]}. Le studio les adapte au
                                        format {ORIENTATION_NAMES[link.orientation]} de votre borne.
                                    </p>
                                </div>
                                <FrameGrid frames={adaptable} variant={variant} onOpen={open} />
                            </section>
                        )}
                    </>
                )}
            </main>

            {viewer}
        </PartyLayout>
    );
}
