<x-oauth.card title="Accès refusé">
    <div class="flex flex-col items-start gap-3">
        <span class="flex size-11 items-center justify-center rounded-full bg-[#edeae4] text-body">
            <svg class="size-4.5" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" aria-hidden="true"><path d="M3.5 3.5l9 9M12.5 3.5l-9 9" /></svg>
        </span>
        <h1 class="font-serif text-3xl leading-[1.1]">Accès refusé</h1>
        <p class="leading-[1.6] text-body">{{ $client->name }} n'a reçu aucun accès à votre back-office. Vous pouvez fermer cet onglet.</p>
    </div>
    <div class="flex flex-wrap gap-2 text-[13px]">
        <a href="{{ $callbackUrl }}" class="rounded-[5px] bg-ink px-4 py-2.5 wrap-anywhere text-cream hover:bg-[#2e2a24] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ink">Revenir à {{ $client->name }}</a>
        <a href="{{ route('admin.parties.index') }}" class="px-2 py-2.5 text-link underline underline-offset-3 hover:text-ink">Aller au back-office</a>
    </div>
</x-oauth.card>
