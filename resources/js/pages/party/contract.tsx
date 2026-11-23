import { Head } from '@inertiajs/react';
import { useState } from 'react';

import ContractHelp from '@/components/party/contract-help';
import PartyLayout from '@/layouts/party-layout';

interface RecapRow {
    label: string;
    value: string;
    detail: string | null;
}

interface Contract {
    event_line: string;
    booth: { name: string; description: string };
    recap: RecapRow[];
    signed_at: string | null;
    /** The signed PDF, once there is one. */
    download_url: string | null;
    /** The Documenso embed, once the contract is sent for signature. */
    signing_url: string | null;
}

interface Props {
    contract: Contract;
}

const SIGNED_DATE = new Intl.DateTimeFormat('fr-FR', { day: 'numeric', month: 'long', year: 'numeric' });

export default function ContractPage({ contract }: Props) {
    const signed = contract.signed_at !== null;
    const [helpOpen, setHelpOpen] = useState(!signed);

    return (
        <PartyLayout>
            <Head title="Votre contrat" />

            <div className="flex flex-col items-center gap-4 border-b border-ink/10 px-5 pt-[clamp(44px,8vh,88px)] pb-[clamp(26px,4vh,44px)] text-center sm:px-10 lg:px-16">
                <div className="font-mono text-[10px] tracking-[0.22em] text-subtle uppercase">
                    Contrat de prestation · espace privé
                </div>
                <h1 className="max-w-[22ch] font-serif text-[clamp(34px,6.5vw,72px)] leading-[0.98] tracking-[-0.015em] text-pretty">
                    {signed ? "Merci, c'est signé" : 'Votre contrat'}
                </h1>
                <div className="h-px w-[34px] bg-ink/20" />
                <div className="text-[13px] tracking-[0.12em] text-muted uppercase">{contract.event_line}</div>
            </div>

            <main className="mx-auto flex w-full max-w-[980px] flex-1 flex-col gap-[clamp(18px,3vw,26px)] px-[clamp(16px,4vw,40px)] pt-[clamp(24px,4vw,44px)] pb-[clamp(48px,6vw,80px)]">
                <div className="flex flex-wrap items-center justify-between gap-x-5 gap-y-2.5">
                    <div data-contract-status className="flex items-center gap-2.5 text-[11px] tracking-[0.16em] text-muted uppercase">
                        <span className={`size-[7px] rounded-full ${signed ? 'bg-signed' : 'bg-pending'}`} />
                        {signed ? `Signé le ${SIGNED_DATE.format(new Date(contract.signed_at!))}` : 'En attente de votre signature'}
                    </div>
                    <button
                        type="button"
                        onClick={() => setHelpOpen(true)}
                        className="cursor-pointer text-[13px] text-link transition-colors hover:text-ink"
                    >
                        Revoir les instructions
                    </button>
                </div>

                {signed && (
                    <div className="flex items-start gap-3.5 rounded border border-ink/14 bg-cream p-[clamp(18px,3vw,24px)]">
                        <svg
                            width="20"
                            height="20"
                            viewBox="0 0 16 16"
                            fill="none"
                            stroke="currentColor"
                            strokeWidth="1.5"
                            strokeLinecap="round"
                            strokeLinejoin="round"
                            aria-hidden="true"
                            className="mt-0.5 flex-none text-signed"
                        >
                            <circle cx="8" cy="8" r="6.4" />
                            <path d="M5.2 8.2 7.2 10.2l3.6-4.2" />
                        </svg>
                        <div className="flex min-w-0 flex-1 flex-col gap-1.75">
                            <span className="text-[11px] tracking-[0.16em] text-signed uppercase">Contrat signé</span>
                            <p className="max-w-[60ch] text-sm leading-relaxed text-body text-pretty">
                                Une copie signée vous a été envoyée par e-mail. Le studio reçoit le contrat en même temps et vous
                                recontacte pour la suite de l'organisation.
                            </p>
                        </div>
                        {contract.download_url && (
                            <a
                                href={contract.download_url}
                                className="self-center text-[13px] whitespace-nowrap text-link transition-colors hover:text-ink"
                            >
                                Télécharger le PDF
                            </a>
                        )}
                    </div>
                )}

                <div className="grid overflow-hidden rounded border border-ink/12 bg-cream sm:grid-cols-2">
                    <div className="flex items-center gap-[clamp(16px,3vw,24px)] p-[clamp(18px,3vw,26px)]">
                        <div className="aspect-[3/4] w-[clamp(76px,12vw,96px)] flex-none rounded-[3px] bg-placeholder" />
                        <div className="flex min-w-0 flex-col gap-1.5">
                            <span className="text-[11px] tracking-[0.16em] text-muted uppercase">Votre prestation</span>
                            <span className="font-serif text-[clamp(26px,3.6vw,34px)] leading-[1.05]">{contract.booth.name}</span>
                            <span className="text-[13px] leading-normal text-muted text-pretty">{contract.booth.description}</span>
                        </div>
                    </div>
                    <div className="flex flex-col justify-center border-t border-ink/9 px-[clamp(18px,3vw,26px)] py-1.5 sm:border-t-0 sm:border-l">
                        {contract.recap.map((row) => (
                            <div key={row.label} className="flex items-start gap-3.5 border-ink/8 py-3.5 not-first:border-t">
                                <span className="w-[74px] flex-none pt-[3px] text-[11px] tracking-[0.14em] text-subtle uppercase">
                                    {row.label}
                                </span>
                                <div className="flex min-w-0 flex-1 flex-col gap-0.5">
                                    <span className="text-[15px]">{row.value}</span>
                                    {row.detail && <span className="text-[13px] leading-normal text-muted">{row.detail}</span>}
                                </div>
                            </div>
                        ))}
                    </div>
                </div>

                <div
                    data-contract-signature
                    className="h-[clamp(560px,78vh,900px)] overflow-hidden rounded border border-ink/12 bg-cream"
                >
                    {contract.signing_url && (
                        <iframe
                            src={contract.signing_url}
                            title="Signature du contrat"
                            allow="clipboard-write"
                            className="block h-full w-full border-none"
                        />
                    )}
                </div>

                <p className="max-w-[70ch] text-[13px] leading-[1.7] text-subtle text-pretty">
                    La signature électronique est opérée par Documenso. Elle a la même valeur qu'une signature manuscrite, et une
                    copie signée vous est envoyée par e-mail.
                </p>
            </main>

            <ContractHelp open={helpOpen} onClose={() => setHelpOpen(false)} />
        </PartyLayout>
    );
}
