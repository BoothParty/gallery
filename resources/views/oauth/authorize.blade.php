@php
    $redirectUri = $request->query('redirect_uri', $client->redirect_uris[0] ?? '');
    $redirectHost = parse_url($redirectUri, PHP_URL_HOST);
@endphp
<x-oauth.card :title="'Autoriser '.$client->name">
    <div class="flex flex-col gap-4.5">
        <div class="flex items-center justify-center gap-2.5" aria-hidden="true">
            <span class="flex size-11.5 items-center justify-center rounded-[10px] bg-[#edeae4] text-[17px] font-semibold">{{ Str::upper(Str::substr($client->name, 0, 1)) }}</span>
            <svg class="size-4 text-subtle" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round"><path d="M3 5.5h10l-2.5-2.5M13 10.5H3l2.5 2.5" /></svg>
            <span class="flex size-11.5 items-center justify-center rounded-[10px] bg-ink text-[13px] font-medium tracking-[.04em] text-cream">BP</span>
        </div>
        <div class="flex flex-col gap-2">
            <h1 class="font-serif text-[clamp(26px,5vw,31px)] leading-[1.1] tracking-[-.005em] text-pretty break-words">{{ $client->name }} demande l'accès à votre back-office</h1>
            <p class="text-[13px] leading-normal text-body">Application connectée via MCP le {{ $client->created_at->locale('fr')->isoFormat('LL') }}.</p>
        </div>
    </div>

    <section class="flex flex-col gap-2.5">
        <h2 class="text-[11px] font-medium tracking-[.12em] text-muted uppercase">Elle pourra</h2>
        <div class="flex flex-col rounded-md border border-line">
            <x-oauth.scope title="Consulter les galeries" detail="Liste, adresse, nombre de photos et date d'expiration de chaque galerie, et locations de la semaine.">
                <rect x="3" y="3" width="18" height="18" rx="2" /><polyline points="11 3 11 11 14 8 17 11 17 3" />
            </x-oauth.scope>
            <x-oauth.scope title="Créer et modifier des galeries" detail="Nouvelle galerie, nom, titre, description et date d'expiration. Facultatif." toggle="write">
                <path d="M12 20h9" /><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z" />
            </x-oauth.scope>
            <x-oauth.scope title="Voir les noms de l'équipe" detail="Pour savoir à qui appartient chaque galerie.">
                <circle cx="12" cy="8" r="4" /><path d="M4 21a8 8 0 0 1 16 0" />
            </x-oauth.scope>
        </div>
    </section>

    <div class="flex flex-col rounded-md bg-surface">
        <div class="flex items-center gap-3 px-3.5 py-3">
            <span class="flex size-8 shrink-0 items-center justify-center rounded-md bg-ink text-[11px] font-medium text-cream" aria-hidden="true">{{ Str::upper(Str::substr($user->name, 0, 1)) }}</span>
            <span class="flex min-w-0 flex-1 flex-col gap-px">
                <span class="text-[11px] text-muted">Autoriser en tant que</span>
                <span class="truncate text-[13px] font-medium" title="{{ $user->name }} · {{ $user->email }}">{{ $user->name }} · {{ $user->email }}</span>
            </span>
            <a href="{{ $request->fullUrlWithQuery(['prompt' => 'login']) }}" class="text-xs whitespace-nowrap text-link underline underline-offset-3 hover:text-ink">Changer de compte</a>
        </div>
        <div class="flex items-center gap-3 border-t border-ink/7 px-3.5 pt-2.5 pb-3">
            <span class="flex w-8 shrink-0 justify-center text-muted">
                <svg class="size-3.75" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 3.2h6.8V10M12.8 3.2 4 12" /></svg>
            </span>
            <span class="min-w-0 flex-1 text-xs leading-[1.45] text-body">Vous serez ensuite redirigé vers <span class="font-mono wrap-anywhere text-ink" title="{{ $redirectUri }}">{{ $redirectHost }}</span></span>
        </div>
    </div>

    <div class="flex flex-col gap-2">
        <form id="approve" method="POST" action="{{ route('passport.authorizations.approve') }}">
            @csrf
            <input type="hidden" name="auth_token" value="{{ $authToken }}">
            <button type="submit" class="w-full cursor-pointer rounded-[5px] bg-ink px-4 py-3 text-cream hover:bg-[#2e2a24] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ink">Autoriser {{ $client->name }}</button>
        </form>
        <form method="POST" action="{{ route('passport.authorizations.deny') }}">
            @csrf
            @method('DELETE')
            <input type="hidden" name="auth_token" value="{{ $authToken }}">
            <button type="submit" class="w-full cursor-pointer rounded-[5px] border border-ink/16 px-4 py-2.75 hover:border-ink/35 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ink">Refuser</button>
        </form>
    </div>

    <p class="border-t border-ink/8 pt-4 text-xs leading-[1.6] text-muted">Vous pourrez révoquer cet accès à tout moment depuis le menu de votre compte › Connected apps. La révocation déconnecte l'application dans la minute.</p>
</x-oauth.card>
