import { useEffect } from 'react';

interface ContractHelpProps {
    open: boolean;
    onClose: () => void;
}

const STEPS = [
    {
        title: 'Relisez le contrat',
        body: 'Il reprend la date, le lieu, la formule choisie et le montant. Si quelque chose ne va pas, écrivez-nous avant de signer.',
    },
    {
        title: 'Signez en bas du document',
        body: "Cliquez sur le champ « Signer ici », puis dessinez ou tapez votre signature. Elle a la même valeur qu'une signature manuscrite.",
    },
    {
        title: 'Le studio reçoit le contrat',
        body: 'Votre contrat signé lui parvient dans la minute. Votre date est alors bloquée au planning du studio.',
    },
] as const;

/**
 * How signing works, in three steps. A bottom sheet on phones, a centred
 * modal from `sm` up.
 */
export default function ContractHelp({ open, onClose }: ContractHelpProps) {
    useEffect(() => {
        if (!open) {
            return;
        }

        const onKeyDown = (event: KeyboardEvent) => {
            if (event.key === 'Escape') {
                onClose();
            }
        };

        window.addEventListener('keydown', onKeyDown);

        return () => window.removeEventListener('keydown', onKeyDown);
    }, [open, onClose]);

    return (
        <>
            <div
                onClick={onClose}
                className="fixed inset-0 z-50 bg-shade/40 backdrop-blur-[2px] transition-opacity duration-250"
                style={{ opacity: open ? 1 : 0, pointerEvents: open ? 'auto' : 'none' }}
            />

            <div
                data-contract-help
                role="dialog"
                aria-modal="true"
                aria-label="Comment signer"
                aria-hidden={!open}
                className={`fixed inset-x-0 bottom-0 z-[51] flex max-h-[88vh] flex-col gap-5.5 overflow-y-auto rounded-t-[14px] bg-surface px-5.5 pt-6.5 pb-[calc(26px+env(safe-area-inset-bottom))] shadow-[0_-12px_40px_rgba(20,18,15,0.22)] transition-all duration-300 ease-[cubic-bezier(.2,.8,.2,1)] sm:inset-x-auto sm:top-1/2 sm:bottom-auto sm:left-1/2 sm:max-h-[86vh] sm:w-[min(620px,calc(100vw-48px))] sm:-translate-x-1/2 sm:-translate-y-1/2 sm:gap-6.5 sm:rounded-[5px] sm:p-[clamp(30px,4vw,44px)] sm:shadow-[0_24px_70px_rgba(20,18,15,0.3)] ${open ? 'translate-y-0 sm:scale-100' : 'translate-y-[104%] sm:scale-97'}`}
                style={{ opacity: open ? 1 : 0, pointerEvents: open ? 'auto' : 'none' }}
            >
                <div className="mx-auto -mt-1.5 h-1 w-[38px] rounded-full bg-ink/15 sm:hidden" />

                <div className="flex flex-col gap-3">
                    <span className="text-[11px] tracking-[0.16em] text-muted uppercase">Comment ça se passe</span>
                    <h2 className="font-serif text-[clamp(26px,4vw,38px)] leading-[1.1] text-pretty">
                        Signer votre contrat en trois étapes
                    </h2>
                </div>

                <ol className="flex flex-col border-b border-ink/12">
                    {STEPS.map((step, index) => (
                        <li key={step.title} className="flex gap-[clamp(16px,3vw,26px)] border-t border-ink/12 py-5">
                            <span className="flex-none pt-1 font-mono text-xs tracking-widest text-subtle">
                                {String(index + 1).padStart(2, '0')}
                            </span>
                            <div className="flex flex-col gap-1.5">
                                <span className="font-serif text-[clamp(19px,2.6vw,23px)] leading-[1.2]">{step.title}</span>
                                <span className="max-w-[52ch] text-sm leading-relaxed text-body text-pretty">{step.body}</span>
                            </div>
                        </li>
                    ))}
                </ol>

                <div className="flex flex-wrap items-center gap-3.5">
                    <button
                        type="button"
                        onClick={onClose}
                        className="cursor-pointer rounded-full bg-ink px-7.5 py-3.75 text-[15px] text-cream transition-colors hover:bg-[#2e2a24]"
                    >
                        Lire le contrat
                    </button>
                    <span className="text-[13px] text-subtle">Comptez environ cinq minutes.</span>
                </div>
            </div>
        </>
    );
}
