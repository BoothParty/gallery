import { Head, router } from '@inertiajs/react';
import { useCallback, useMemo, useState } from 'react';

import { NO_FILTERS, Swatch, matchesFilters, usedOptions, type FrameFilters, type FrameOptions } from '@/components/party/frame-filters';
import FramePreview, { HeartIcon, ORIENTATION_NAMES, type CatalogFrame, type FrameOrientation, type FrameVariant } from '@/components/party/frame-preview';
import { useFrameViewer } from '@/components/party/frame-viewer';
import FramesStickyBar from '@/components/party/frames-sticky-bar';
import GalleryNotice from '@/components/party/gallery-notice';
import SendPanel, { type SendRequest } from '@/components/party/send-panel';
import PartyLayout from '@/layouts/party-layout';
import { onAnyFailure } from '@/lib/request-failure';

interface Props {
    link: { orientation: FrameOrientation; url: string; client_name: string; client_email: string };
    frames: CatalogFrame[];
    options: FrameOptions;
    /** Ids of the frames the client hearted, in the order they did. */
    favorites: string[];
}

interface FrameGridProps {
    frames: CatalogFrame[];
    variant: FrameVariant;
    onOpen: (id: string) => void;
    favorites: string[];
    onToggleFavorite: (id: string) => void;
}

/** Previews fill a 316 px tall cell: portrait frames by their height, landscape ones by their width. */
const TILE_EDGE: Record<FrameOrientation, number> = { portrait: 262, landscape: 232 };

function FrameGrid({ frames, variant, onOpen, favorites, onToggleFavorite }: FrameGridProps) {
    return (
        <div className="grid grid-cols-[repeat(auto-fill,minmax(min(100%,250px),1fr))] gap-x-3 gap-y-[clamp(22px,3vw,36px)] sm:gap-x-5">
            {frames.map((frame) => {
                const favorite = favorites.includes(frame.id);

                return (
                    <article key={frame.id} data-frame={frame.id} className="flex flex-col gap-3">
                        <div className="relative">
                            <button
                                type="button"
                                onClick={() => onOpen(frame.id)}
                                aria-label={`Voir ${frame.name} en grand`}
                                className="flex h-[316px] w-full cursor-zoom-in items-center justify-center rounded-[3px] bg-placeholder px-3"
                            >
                                <FramePreview frame={frame} variant={variant} edge={TILE_EDGE[frame.orientation]} />
                            </button>
                            <button
                                type="button"
                                aria-pressed={favorite}
                                aria-label={favorite ? `Retirer ${frame.name} des favoris` : `Ajouter ${frame.name} aux favoris`}
                                onClick={() => onToggleFavorite(frame.id)}
                                className={`absolute top-2.5 right-2.5 flex size-9 cursor-pointer items-center justify-center rounded-full bg-cream/94 shadow-[0_1px_3px_rgba(23,21,18,0.14)] transition-transform hover:scale-108 ${
                                    favorite ? 'text-heart' : 'text-ink'
                                }`}
                            >
                                <HeartIcon filled={favorite} />
                            </button>
                        </div>
                        <h2 className="px-0.5 font-serif text-[22px] leading-tight">{frame.name}</h2>
                    </article>
                );
            })}
        </div>
    );
}

interface FavoritesBarProps {
    frames: CatalogFrame[];
    options: FrameOptions;
    hidden: boolean;
    onSend: () => void;
}

/** Follows the client down the page once they hearted a frame: up to three of their colours, how many, and the way to send them. */
function FavoritesBar({ frames, options, hidden, onSend }: FavoritesBarProps) {
    const shown = !hidden && frames.length > 0;

    return (
        <div
            data-favorites-bar
            aria-hidden={!shown}
            className={`fixed bottom-[72px] left-1/2 z-30 flex max-w-[calc(100vw-24px)] -translate-x-1/2 items-center gap-3.5 rounded-full bg-ink py-[7px] pr-[7px] pl-3.5 text-cream shadow-[0_12px_32px_rgba(20,18,15,0.25)] transition-[opacity,translate] duration-250 ${
                shown ? 'translate-y-0 opacity-100' : 'pointer-events-none translate-y-5 opacity-0'
            }`}
        >
            <span className="flex pl-1">
                {frames.slice(0, 3).map((frame, index) => (
                    <span key={frame.id} className={`rounded-full shadow-[0_0_0_2px_var(--color-ink)] ${index > 0 ? '-ml-[7px]' : ''}`}>
                        <Swatch hex={options.colors.find((color) => color.id === frame.color)?.hex} size={22} />
                    </span>
                ))}
            </span>
            <span className="text-sm whitespace-nowrap">
                {frames.length} {frames.length > 1 ? 'favoris' : 'favori'}
            </span>
            <button type="button" onClick={onSend} className="cursor-pointer rounded-full bg-cream px-[18px] py-2.5 text-sm whitespace-nowrap text-ink hover:bg-[#efece6]">
                Envoyer au studio
            </button>
        </div>
    );
}

export default function Frames({ link, frames, options, favorites }: Props) {
    const [variant, setVariant] = useState<FrameVariant>('x1');
    const [filters, setFilters] = useState<FrameFilters>(NO_FILTERS);
    const [sheetOpen, setSheetOpen] = useState(false);
    const [send, setSend] = useState<SendRequest | null>(null);
    const offered = useMemo(() => usedOptions(options, frames), [options, frames]);
    const shown = frames.filter((frame) => matchesFilters(frame, filters, favorites));
    const fitting = shown.filter((frame) => frame.orientation === link.orientation);
    const adaptable = shown.filter((frame) => frame.orientation !== link.orientation);
    const otherOrientation: FrameOrientation = link.orientation === 'portrait' ? 'landscape' : 'portrait';
    // A hearted frame the studio took off the catalogue since is not counted.
    const favoriteFrames = favorites.flatMap((id) => frames.find((frame) => frame.id === id) ?? []);

    /** Shown at once; the server's answer confirms it, or a failure takes it back. */
    const toggleFavorite = (id: string) => {
        const adding = !favorites.includes(id);
        const visit = router.optimistic<Props>((props) => ({
            favorites: adding ? [...props.favorites, id] : props.favorites.filter((favorite) => favorite !== id),
        }));
        const visitOptions = { preserveScroll: true, preserveState: true, only: ['favorites'], ...onAnyFailure(() => {}) };
        const url = `${link.url}/favoris/${id}`;

        if (adding) {
            visit.put(url, {}, visitOptions);
        } else {
            visit.delete(url, visitOptions);
        }
    };

    const { open, close, viewer } = useFrameViewer({
        frames: [...fitting, ...adaptable],
        variant,
        orientation: link.orientation,
        actions: (frame) => {
            const favorite = favorites.includes(frame.id);

            return (
                <>
                    <button
                        type="button"
                        aria-pressed={favorite}
                        onClick={() => toggleFavorite(frame.id)}
                        className="inline-flex cursor-pointer items-center gap-[9px] rounded-full border border-cream/28 px-4 py-[11px] text-[13px] text-cream hover:border-cream md:px-[22px] md:py-[13px] md:text-sm"
                    >
                        <HeartIcon filled={favorite} size={15} />
                        {favorite ? 'Dans mes favoris' : 'Ajouter aux favoris'}
                    </button>
                    <button
                        type="button"
                        onClick={() => openSend({ mode: 'one', frameId: frame.id })}
                        className="cursor-pointer rounded-full bg-cream px-4 py-[11px] text-[13px] text-ink hover:bg-[#efece6] md:px-6 md:py-[13px] md:text-sm"
                    >
                        Choisir ce cadre
                    </button>
                </>
            );
        },
    });

    /** The panel takes over from the viewer. */
    function openSend(request: SendRequest) {
        close();
        setSheetOpen(false);
        setSend(request);
    }
    const closeSend = useCallback(() => setSend(null), []);
    const noFavoritesYet = filters.favorites && favoriteFrames.length === 0;
    const grid = { variant, onOpen: open, favorites, onToggleFavorite: toggleFavorite };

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
                    favoriteCount={favoriteFrames.length}
                    sheetOpen={sheetOpen}
                    onSheetOpenChange={setSheetOpen}
                />
            )}

            <main className="mx-auto flex w-full max-w-[1440px] grow flex-col gap-[clamp(16px,2.4vw,26px)] px-4 pt-[clamp(18px,3vw,34px)] pb-[clamp(48px,6vw,88px)] sm:px-8 lg:px-12">
                {frames.length === 0 ? (
                    <GalleryNotice heading="Les cadres arrivent bientôt">
                        Le studio prépare encore ses modèles. Revenez sur cette page un peu plus tard.
                    </GalleryNotice>
                ) : shown.length === 0 ? (
                    <GalleryNotice
                        heading={noFavoritesYet ? 'Pas encore de favoris' : 'Aucun cadre pour ces filtres'}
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
                        {noFavoritesYet
                            ? "Touchez le cœur d'un cadre pour retrouver ici ceux qui vous plaisent."
                            : 'Essayez un autre événement ou une autre couleur : le studio peut aussi adapter un modèle à vos teintes.'}
                    </GalleryNotice>
                ) : (
                    <>
                        {fitting.length > 0 && <FrameGrid frames={fitting} {...grid} />}

                        {adaptable.length > 0 && (
                            <section data-frames-adaptable className="flex flex-col gap-[clamp(16px,2.4vw,26px)]">
                                <div className={`flex flex-col gap-1.5 ${fitting.length > 0 ? 'mt-2 border-t border-line pt-[clamp(20px,3vw,36px)]' : ''}`}>
                                    <h2 className="font-serif text-[clamp(24px,3vw,32px)] leading-tight">Aussi adaptables à votre borne</h2>
                                    <p className="max-w-[60ch] text-sm leading-relaxed text-body text-pretty">
                                        Ces modèles ont été créés au format {ORIENTATION_NAMES[otherOrientation]}. Le studio les adapte au
                                        format {ORIENTATION_NAMES[link.orientation]} de votre borne.
                                    </p>
                                </div>
                                <FrameGrid frames={adaptable} {...grid} />
                            </section>
                        )}
                    </>
                )}
            </main>

            <section className="flex flex-col items-center gap-[18px] border-t border-line px-5 py-[clamp(48px,8vw,88px)] text-center">
                <h2 className="font-serif text-[clamp(26px,3.6vw,36px)] leading-[1.1]">Vous ne trouvez pas votre bonheur&nbsp;?</h2>
                <button
                    type="button"
                    onClick={() => openSend({ mode: 'custom', frameId: null })}
                    className="cursor-pointer rounded-full border border-ink/22 px-7 py-[15px] text-[15px] transition-colors hover:border-ink"
                >
                    Demander un cadre sur mesure
                </button>
            </section>

            <FavoritesBar frames={favoriteFrames} options={options} hidden={sheetOpen || send !== null} onSend={() => openSend({ mode: 'favorites', frameId: null })} />

            <SendPanel
                request={send}
                onChange={setSend}
                onClose={closeSend}
                frames={frames}
                favorites={favoriteFrames}
                onToggleFavorite={toggleFavorite}
                variant={variant}
                link={link}
            />

            {viewer}
        </PartyLayout>
    );
}
