<x-oauth.card title="Accès autorisé" :refresh-to="$callbackUrl">
    <div class="flex flex-col items-start gap-3">
        <span class="flex size-11 items-center justify-center rounded-full bg-signed/14 text-signed">
            <svg class="size-5" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3.6 8.4 6.6 11.4l5.8-6.6" /></svg>
        </span>
        <h1 class="font-serif text-3xl leading-[1.1]">Accès autorisé</h1>
        <p class="leading-[1.6] text-body">{{ $client->name }} peut désormais {{ $canWrite ? 'consulter, créer et modifier vos galeries' : 'consulter vos galeries' }}. Retour vers <a href="{{ $callbackUrl }}" class="font-mono text-[13px] wrap-anywhere text-ink underline underline-offset-3">{{ parse_url($callbackUrl, PHP_URL_HOST) }}</a>…</p>
    </div>
    <div class="h-0.75 overflow-hidden rounded-full bg-ink/8" aria-hidden="true">
        <div class="h-full bg-ink motion-safe:animate-fill"></div>
    </div>
    <p class="text-xs leading-[1.6] text-muted">Rien ne se passe ? Vous pouvez fermer cet onglet et revenir dans votre application.</p>
</x-oauth.card>
