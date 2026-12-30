<x-oauth.card title="Demande non valide">
    <div class="flex flex-col items-start gap-3">
        <span class="flex size-11 items-center justify-center rounded-full bg-pending/10 text-pending">
            <svg class="size-5" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" aria-hidden="true"><circle cx="8" cy="8" r="6.2" /><path d="M8 4.8v3.6M8 11h.01" /></svg>
        </span>
        <h1 class="font-serif text-3xl leading-[1.1]">Cette demande n'est plus valide</h1>
        <p class="leading-[1.6] text-body">Le lien a expiré, ou l'adresse de retour ne correspond pas à l'application enregistrée. Relancez la connexion depuis votre application.</p>
    </div>
    <span class="self-start rounded bg-[#f1eee8] px-2.5 py-1.5 font-mono text-xs text-body">{{ $error }}</span>
</x-oauth.card>
