import { useEffect, useRef, useState } from 'react';

import { Swatch, type FrameOptions } from '@/components/party/frame-filters';
import { shownVariant, type CatalogFrame } from '@/components/party/frame-preview';

/** What the questionnaire asks: one event at most, any themes and colours. */
export interface FrameAnswers {
    category: number | null;
    themes: number[];
    colors: number[];
}

export const NO_ANSWERS: FrameAnswers = { category: null, themes: [], colors: [] };

/** How well a frame suits the answers: two points when one of its themes was picked, two when one of its colours was. */
export function answerScore(frame: CatalogFrame, answers: FrameAnswers | null): number {
    if (answers === null) {
        return 0;
    }

    const picked = (ids: number[], answered: number[]) => (ids.some((id) => answered.includes(id)) ? 2 : 0);

    return picked(frame.themes, answers.themes) + picked(frame.colors, answers.colors);
}

const STEPS = [
    { title: 'Quel est votre événement ?', help: "Nous vous montrerons d'abord les cadres pensés pour lui." },
    { title: 'Quelle ambiance vous ressemble ?', help: 'Plusieurs choix possibles. Les cadres correspondants passeront en premier.' },
    { title: 'Des couleurs en tête ?', help: 'Celles de votre décoration ou de votre faire-part. Plusieurs choix possibles.' },
];

const toggle = (values: number[], value: number) => (values.includes(value) ? values.filter((other) => other !== value) : [...values, value]);

interface FrameWizardProps {
    open: boolean;
    /** Leaves without applying anything. */
    onClose: () => void;
    onFinish: (answers: FrameAnswers) => void;
    /** The values the frames carry. */
    options: FrameOptions;
    frames: CatalogFrame[];
}

/**
 * « Trouver mon cadre »: the event, then the themes, then the colours, in
 * three steps. Choosing the event moves on by itself. The answers stay for
 * when the client comes back to change them.
 */
export default function FrameWizard({ open, onClose, onFinish, options, frames }: FrameWizardProps) {
    const [step, setStep] = useState(0);
    const [answers, setAnswers] = useState<FrameAnswers>(NO_ANSWERS);
    // « Autre » is an answer too: the event step was answered once anything was picked.
    const [eventAnswered, setEventAnswered] = useState(false);
    const advance = useRef<ReturnType<typeof setTimeout> | undefined>(undefined);

    useEffect(() => {
        if (!open) {
            return;
        }

        setStep(0);
        const onKeyDown = (event: KeyboardEvent) => event.key === 'Escape' && onClose();
        window.addEventListener('keydown', onKeyDown);

        return () => {
            window.removeEventListener('keydown', onKeyDown);
            clearTimeout(advance.current);
        };
    }, [open, onClose]);

    const matching = frames.filter((frame) => answers.category === null || frame.categories.includes(answers.category)).length;

    const chooseEvent = (category: number | null) => {
        setAnswers({ ...answers, category });
        setEventAnswered(true);
        clearTimeout(advance.current);
        advance.current = setTimeout(() => setStep(1), 220);
    };

    const next = () => (step < 2 ? setStep(step + 1) : onFinish(answers));
    const nextLabel = step === 2 ? 'Voir mes cadres' : step === 0 && !eventAnswered ? 'Passer' : 'Continuer';

    const choice = (on: boolean) =>
        `flex cursor-pointer flex-col items-start gap-1.5 rounded border px-[15px] py-3.5 text-left transition-colors ${
            on ? 'border-ink bg-ink text-cream' : 'border-ink/14 bg-cream text-ink hover:border-ink'
        }`;
    const pick = (on: boolean) => `flex cursor-pointer rounded border bg-cream text-left text-ink ${on ? 'border-ink shadow-[inset_0_0_0_1px_var(--color-ink)]' : 'border-ink/14 hover:border-ink'}`;

    return (
        <>
            <div
                aria-hidden="true"
                onClick={onClose}
                className={`fixed inset-0 z-[80] bg-shade/45 backdrop-blur-[3px] transition-opacity duration-250 ${open ? 'opacity-100' : 'pointer-events-none opacity-0'}`}
            />
            <div
                role="dialog"
                aria-modal="true"
                aria-label="Trouver mon cadre"
                inert={!open}
                data-frame-wizard
                className={`fixed inset-x-0 bottom-0 z-[81] flex max-h-[92vh] flex-col gap-5 overflow-y-auto rounded-t-[14px] bg-surface px-[18px] pt-[22px] pb-[calc(22px+env(safe-area-inset-bottom))] transition duration-300 ease-[cubic-bezier(.2,.8,.2,1)] sm:inset-x-auto sm:top-1/2 sm:bottom-auto sm:left-1/2 sm:max-h-[90vh] sm:w-[min(680px,calc(100vw-40px))] sm:-translate-x-1/2 sm:gap-[22px] sm:rounded-md sm:px-[30px] sm:pt-7 sm:pb-[26px] sm:shadow-[0_30px_80px_rgba(20,18,15,0.3)] ${
                    open ? 'translate-y-0 sm:-translate-y-1/2 sm:scale-100 sm:opacity-100' : 'invisible translate-y-[104%] sm:-translate-y-1/2 sm:scale-97 sm:opacity-0'
                }`}
            >
                <div className="flex items-center justify-between gap-4">
                    <span className="text-[11px] tracking-[0.16em] text-muted uppercase">Trouver mon cadre · {step + 1} sur 3</span>
                    <button type="button" onClick={onClose} className="cursor-pointer text-[13px] text-muted hover:text-ink">
                        Voir tous les cadres
                    </button>
                </div>
                <div className="grid grid-cols-3 gap-1.5" aria-hidden="true">
                    {STEPS.map((_, index) => (
                        <span key={index} className={`block h-0.5 rounded-sm transition-colors duration-300 ${index <= step ? 'bg-ink' : 'bg-ink/14'}`} />
                    ))}
                </div>
                <div className="flex flex-col gap-2">
                    <h2 className="font-serif text-[clamp(27px,4vw,38px)] leading-[1.08] text-pretty">{STEPS[step].title}</h2>
                    <p className="text-sm leading-relaxed text-body">{STEPS[step].help}</p>
                </div>

                {step === 0 && (
                    <div className="grid grid-cols-[repeat(auto-fill,minmax(min(100%,168px),1fr))] gap-2">
                        {[...options.categories, { id: null, label: 'Autre', help: 'Je ne sais pas encore' }].map((option) => {
                            const on = eventAnswered && answers.category === option.id;

                            return (
                                <button key={option.id ?? 'other'} type="button" aria-pressed={on} onClick={() => chooseEvent(option.id)} className={choice(on)}>
                                    <span className="font-serif text-[22px] leading-[1.1]">{option.label}</span>
                                    {option.help && <span className={`text-xs leading-snug ${on ? 'text-cream/70' : 'text-muted'}`}>{option.help}</span>}
                                </button>
                            );
                        })}
                    </div>
                )}

                {step === 1 && (
                    <div className="grid grid-cols-[repeat(auto-fill,minmax(min(100%,150px),1fr))] gap-2">
                        {options.themes.map((option) => {
                            const on = answers.themes.includes(option.id);
                            const sample = frames.find((frame) => frame.id === option.sample_frame);
                            const images = sample ? sample.variants[shownVariant(sample, 'x1')] : null;

                            return (
                                <button
                                    key={option.id}
                                    type="button"
                                    aria-pressed={on}
                                    onClick={() => setAnswers({ ...answers, themes: toggle(answers.themes, option.id) })}
                                    className={`${pick(on)} flex-col items-stretch gap-2.5 px-2 pt-2 pb-[11px]`}
                                >
                                    {images && (
                                        <span className="flex h-24 items-center justify-center rounded-[2px] bg-placeholder p-1.5">
                                            <img src={images.thumbnail} alt="" className="max-h-full max-w-full rounded-[1px] object-contain shadow-[0_1px_2px_rgba(23,21,18,0.12)]" />
                                        </span>
                                    )}
                                    <span className="flex items-center justify-between gap-2">
                                        <span className="text-sm font-medium">{option.label}</span>
                                        <span
                                            aria-hidden="true"
                                            className={`flex size-[18px] shrink-0 items-center justify-center rounded-full border ${on ? 'border-ink bg-ink' : 'border-ink/25'}`}
                                        >
                                            {on && (
                                                <svg width="10" height="10" viewBox="0 0 12 12" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round" className="text-cream">
                                                    <path d="M2 6.4 4.6 9 10 3.2" />
                                                </svg>
                                            )}
                                        </span>
                                    </span>
                                </button>
                            );
                        })}
                    </div>
                )}

                {step === 2 && (
                    <div className="grid grid-cols-[repeat(auto-fill,minmax(min(100%,128px),1fr))] gap-2">
                        {options.colors.map((option) => {
                            const on = answers.colors.includes(option.id);

                            return (
                                <button
                                    key={option.id}
                                    type="button"
                                    aria-pressed={on}
                                    onClick={() => setAnswers({ ...answers, colors: toggle(answers.colors, option.id) })}
                                    className={`${pick(on)} items-center gap-2.5 px-3 py-2.5`}
                                >
                                    <Swatch hex={option.hex} size={30} />
                                    <span className="text-[13px] leading-[1.3]">{option.label}</span>
                                </button>
                            );
                        })}
                    </div>
                )}

                <div className="flex flex-wrap items-center gap-3 pt-1">
                    <button type="button" onClick={() => setStep(Math.max(0, step - 1))} className={`cursor-pointer text-sm text-muted hover:text-ink ${step === 0 ? 'invisible' : ''}`}>
                        Retour
                    </button>
                    <span data-wizard-count className="min-w-[120px] flex-1 text-[13px] text-muted">
                        {matching} {matching > 1 ? 'cadres correspondent' : 'cadre correspond'}
                    </span>
                    <button type="button" onClick={next} className="cursor-pointer rounded-full bg-ink px-[26px] py-3.5 text-[15px] text-cream hover:bg-[#2e2a24]">
                        {nextLabel}
                    </button>
                </div>
            </div>
        </>
    );
}
