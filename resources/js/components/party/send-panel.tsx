import { useForm } from '@inertiajs/react';
import { useEffect, useState } from 'react';

import { shownVariant, type CatalogFrame, type FrameVariant } from '@/components/party/frame-preview';
import { onAnyFailure } from '@/lib/request-failure';

export type SendMode = 'one' | 'favorites' | 'custom';

/** What the panel is open on: the frame chosen (mode « one »), the favourites, or an idea of the client's own. */
export interface SendRequest {
    mode: SendMode;
    frameId: string | null;
}

const COMMENT: Record<SendMode, { label: string; help: string; placeholder: string }> = {
    one: {
        label: 'Vos modifications',
        help: "Précisez-nous tout : le type d'événement, les textes à faire figurer (prénoms, date, message), les éléments graphiques à ajouter, modifier ou retirer, les couleurs, un logo…",
        placeholder: 'Ex. : mariage le 12 juin 2027, « Camille & Antoine ». Remplacer le feuillage par des fleurs blanches et ajouter notre logo en bas.',
    },
    favorites: {
        label: 'Un commentaire',
        help: "Précisez-nous tout : le type d'événement, les textes à faire figurer (prénoms, date, message), ce qui vous plaît dans chaque cadre et les éléments graphiques à ajouter, modifier ou retirer.",
        placeholder: 'Ex. : mariage le 12 juin 2027, « Camille & Antoine ». La typographie de l’un avec les couleurs de l’autre.',
    },
    custom: {
        label: 'Votre idée',
        help: "Précisez-nous tout : le type d'événement, les textes à faire figurer (prénoms, date, message), l'ambiance, les couleurs, les éléments graphiques, un logo…",
        placeholder: 'Ex. : anniversaire de 40 ans le 3 mai, tons bleu marine et or, initiales entrelacées et motif de vagues.',
    },
};

const EMAIL = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

interface SendPanelProps {
    /** Null keeps the panel closed. */
    request: SendRequest | null;
    onChange: (request: SendRequest) => void;
    onClose: () => void;
    /** Every frame of the page, to find the one chosen. */
    frames: CatalogFrame[];
    /** The frames the client hearted, in the order they did. */
    favorites: CatalogFrame[];
    onToggleFavorite: (id: string) => void;
    /** The version the thumbnails show. */
    variant: FrameVariant;
    link: { url: string; client_name: string; client_email: string };
}

function CloseIcon() {
    return (
        <svg width="12" height="12" viewBox="0 0 14 14" fill="none" stroke="currentColor" strokeWidth="1.5" strokeLinecap="round" aria-hidden="true">
            <path d="M2.5 2.5l9 9m0-9l-9 9" />
        </svg>
    );
}

/**
 * Sends the studio the frame chosen, the favourites or an idea of the
 * client's own: on the right on a wide screen, a sheet rising from the
 * bottom on a phone. Name and email come filled in from the link. What is
 * missing shows by the button, which waits for it.
 */
export default function SendPanel({ request, onChange, onClose, frames, favorites, onToggleFavorite, variant, link }: SendPanelProps) {
    const open = request !== null;
    const mode = request?.mode ?? 'favorites';
    const [sent, setSent] = useState<{ mode: SendMode; count: number; email: string } | null>(null);
    const [failed, setFailed] = useState(false);
    const form = useForm({ comment: '', client_name: link.client_name, client_email: link.client_email });
    const { clearErrors } = form;

    useEffect(() => {
        if (!open) {
            setSent(null);
            setFailed(false);
            clearErrors();

            return;
        }

        const onKeyDown = (event: KeyboardEvent) => event.key === 'Escape' && onClose();
        window.addEventListener('keydown', onKeyDown);

        return () => window.removeEventListener('keydown', onKeyDown);
    }, [open, onClose, clearErrors]);

    const chosen = frames.find((frame) => frame.id === request?.frameId);
    const rows = mode === 'one' ? (chosen ? [chosen] : []) : mode === 'favorites' ? favorites : [];
    const missing = !form.data.client_name.trim()
        ? 'Indiquez votre nom.'
        : !EMAIL.test(form.data.client_email.trim())
          ? 'Indiquez un e-mail valide.'
          : mode === 'favorites' && rows.length === 0
            ? 'Ajoutez au moins un favori.'
            : mode === 'custom' && !form.data.comment.trim()
              ? 'Décrivez votre idée de cadre.'
              : '';
    const note = failed ? "La demande n'a pas pu partir. Réessayez dans un instant." : (Object.values(form.errors)[0] ?? missing);

    const tabs: [SendMode, string][] = [
        ...(request?.frameId ? [['one', 'Ce cadre'] as [SendMode, string]] : []),
        ['favorites', favorites.length > 0 ? `Mes favoris (${favorites.length})` : 'Mes favoris'],
        ['custom', 'Sur mesure'],
    ];

    const remove = (frame: CatalogFrame) => {
        if (mode === 'favorites') {
            onToggleFavorite(frame.id);
        } else {
            onChange({ mode: favorites.length > 0 ? 'favorites' : 'custom', frameId: null });
        }
    };

    const submit = () => {
        if (missing || form.processing) {
            return;
        }

        const ids = rows.map((frame) => frame.id);
        setFailed(false);
        form.transform((data) => ({ ...data, mode, frames: ids }));
        form.post(`${link.url}/demandes`, {
            preserveScroll: true,
            preserveState: true,
            only: ['favorites'],
            onSuccess: () => {
                setSent({ mode, count: ids.length, email: form.data.client_email.trim() });
                form.setData('comment', '');
            },
            ...onAnyFailure((errors) => setFailed(errors === undefined)),
        });
    };

    const submitLabel = mode === 'custom' ? 'Envoyer ma demande' : rows.length > 1 ? `Envoyer ${rows.length} cadres` : 'Envoyer ce cadre';
    const fieldClass = 'w-full rounded-[3px] border border-ink/16 bg-cream px-[13px] py-[11px] text-sm text-ink focus:border-ink focus:outline-none';
    const sectionLabel = 'text-[11px] tracking-[0.16em] text-muted uppercase';

    return (
        <>
            <div
                aria-hidden="true"
                onClick={onClose}
                className={`fixed inset-0 z-[88] bg-shade/42 transition-opacity duration-250 ${open ? 'opacity-100' : 'pointer-events-none opacity-0'}`}
            />
            <aside
                role="dialog"
                aria-modal="true"
                aria-label="Envoyer au studio"
                inert={!open}
                data-send-panel
                className={`fixed inset-x-0 bottom-0 z-[89] flex h-[94vh] flex-col rounded-t-[14px] bg-surface transition-transform duration-300 ease-[cubic-bezier(.2,.8,.2,1)] md:inset-y-0 md:left-auto md:h-auto md:w-[min(540px,100vw)] md:rounded-none md:shadow-[-24px_0_60px_rgba(20,18,15,0.18)] ${
                    open ? 'translate-0' : 'invisible translate-y-[104%] md:translate-x-[104%] md:translate-y-0'
                }`}
            >
                {sent ? (
                    <div className="flex flex-1 flex-col items-center justify-center gap-4 px-7 py-10 text-center">
                        <span className="flex size-[52px] items-center justify-center rounded-full bg-signed/14 text-signed">
                            <svg width="22" height="22" viewBox="0 0 16 16" fill="none" stroke="currentColor" strokeWidth="1.6" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
                                <path d="M3.6 8.4 6.6 11.4l5.8-6.6" />
                            </svg>
                        </span>
                        <span className="font-serif text-[34px] leading-[1.05]">Demande envoyée</span>
                        <p className="max-w-[36ch] text-[15px] leading-relaxed text-body">
                            {sent.mode === 'custom'
                                ? 'Votre idée de cadre est entre nos mains.'
                                : sent.count > 1
                                  ? `Vos ${sent.count} cadres sont entre nos mains.`
                                  : 'Votre cadre est entre nos mains.'}{' '}
                            Nous vous répondrons à {sent.email}.
                        </p>
                        <button type="button" onClick={onClose} className="mt-1.5 cursor-pointer rounded-full bg-ink px-[26px] py-3.5 text-[15px] text-cream hover:bg-[#2e2a24]">
                            Retour aux cadres
                        </button>
                    </div>
                ) : (
                    <>
                        <div className="flex shrink-0 flex-col gap-4 px-6 pt-[22px]">
                            <div className="flex items-start justify-between gap-3">
                                <div className="flex flex-col gap-1.5">
                                    <span className="font-serif text-[30px] leading-[1.05]">Envoyer au studio</span>
                                    <span className="text-sm leading-normal text-body">Nous adaptons le cadre et vous envoyons une maquette.</span>
                                </div>
                                <button type="button" aria-label="Fermer" onClick={onClose} className="flex size-9 shrink-0 cursor-pointer items-center justify-center rounded-full border border-ink/14 hover:border-ink">
                                    <CloseIcon />
                                </button>
                            </div>
                            <div role="tablist" aria-label="Que souhaitez-vous envoyer ?" className="flex max-w-full gap-0.5 self-start overflow-x-auto rounded-full bg-ink/7 p-[3px]">
                                {tabs.map(([key, label]) => (
                                    <button
                                        key={key}
                                        type="button"
                                        role="tab"
                                        aria-selected={mode === key}
                                        onClick={() => request && onChange({ ...request, mode: key })}
                                        className={`cursor-pointer rounded-full px-[13px] py-[7px] text-[13px] whitespace-nowrap ${
                                            mode === key ? 'bg-cream text-ink shadow-[0_1px_3px_rgba(23,21,18,0.12)]' : 'text-body hover:text-ink'
                                        }`}
                                    >
                                        {label}
                                    </button>
                                ))}
                            </div>
                        </div>

                        <div className="flex min-h-0 flex-1 flex-col gap-6 overflow-y-auto px-6 pt-5 pb-6">
                            {rows.length > 0 && (
                                <div className="flex flex-col border-t border-ink/10">
                                    {rows.map((frame) => {
                                        const images = frame.variants[shownVariant(frame, variant)];

                                        return (
                                            <div key={frame.id} data-send-frame={frame.id} className="flex items-center gap-3.5 border-b border-ink/10 py-3">
                                                <span className="flex h-[72px] w-16 shrink-0 items-center justify-center rounded-[3px] bg-placeholder p-1.5">
                                                    {images && <img src={images.thumbnail} alt="" className="max-h-full max-w-full rounded-[1px] object-contain" />}
                                                </span>
                                                <span className="min-w-0 flex-1 font-serif text-xl leading-tight">{frame.name}</span>
                                                <button
                                                    type="button"
                                                    aria-label={`Retirer ${frame.name}`}
                                                    title="Retirer"
                                                    onClick={() => remove(frame)}
                                                    className="flex size-[30px] shrink-0 cursor-pointer items-center justify-center rounded-full border border-ink/14 hover:border-ink"
                                                >
                                                    <CloseIcon />
                                                </button>
                                            </div>
                                        );
                                    })}
                                </div>
                            )}
                            {mode === 'favorites' && rows.length === 0 && (
                                <p className="rounded border border-dashed border-ink/20 p-[18px] text-sm leading-relaxed text-body">
                                    Vous n'avez pas encore de favori. Touchez le cœur d'un cadre dans la galerie pour l'ajouter ici.
                                </p>
                            )}

                            <label className="flex flex-col gap-2.5">
                                <span className={sectionLabel}>{COMMENT[mode].label}</span>
                                <span className="text-sm leading-relaxed text-body">{COMMENT[mode].help}</span>
                                <textarea
                                    value={form.data.comment}
                                    onChange={(event) => form.setData('comment', event.target.value)}
                                    rows={5}
                                    placeholder={COMMENT[mode].placeholder}
                                    className={`${fieldClass} min-h-[120px] resize-y leading-normal`}
                                />
                            </label>

                            <div className="flex flex-col gap-2.5">
                                <span className={sectionLabel}>Pour vous répondre</span>
                                <div className="grid grid-cols-[repeat(auto-fit,minmax(min(100%,180px),1fr))] gap-2.5">
                                    <label className="flex flex-col gap-1.5">
                                        <span className="text-[13px] text-body">Nom</span>
                                        <input value={form.data.client_name} onChange={(event) => form.setData('client_name', event.target.value)} autoComplete="name" className={fieldClass} />
                                    </label>
                                    <label className="flex flex-col gap-1.5">
                                        <span className="text-[13px] text-body">E-mail</span>
                                        <input
                                            type="email"
                                            value={form.data.client_email}
                                            onChange={(event) => form.setData('client_email', event.target.value)}
                                            autoComplete="email"
                                            className={fieldClass}
                                        />
                                    </label>
                                </div>
                            </div>
                        </div>

                        <div className="flex shrink-0 flex-wrap items-center gap-x-3.5 gap-y-2.5 border-t border-ink/10 px-6 pt-3.5 pb-[calc(16px+env(safe-area-inset-bottom))]">
                            <span data-send-note className="min-w-[140px] flex-1 text-[13px] text-muted">
                                {note}
                            </span>
                            <button
                                type="button"
                                onClick={submit}
                                disabled={missing !== '' || form.processing}
                                className="cursor-pointer rounded-full bg-ink px-6 py-3.5 text-[15px] whitespace-nowrap text-cream disabled:cursor-not-allowed disabled:opacity-35"
                            >
                                {submitLabel}
                            </button>
                        </div>
                    </>
                )}
            </aside>
        </>
    );
}
