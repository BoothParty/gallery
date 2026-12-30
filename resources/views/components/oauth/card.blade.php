@props(['title', 'refreshTo' => null])
<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <meta name="referrer" content="no-referrer">
    @if ($refreshTo)
        <meta http-equiv="refresh" content="2;url={{ $refreshTo }}">
    @endif
    <title>{{ $title }} · {{ config('app.name') }}</title>
    @vite('resources/css/app.css')
</head>

<body>
    <div class="flex min-h-dvh flex-col items-center bg-surface px-4 pt-[clamp(28px,7vh,72px)] pb-24 font-sans text-sm text-ink">
        <img src="/logo.svg" alt="BoothParty" class="mb-5.5 h-7.5 w-auto">
        <main class="flex w-full max-w-[468px] flex-col gap-5.5 rounded-lg border border-line bg-cream p-[clamp(22px,5vw,30px)] shadow-[0_1px_2px_rgba(23,21,18,.04),0_14px_40px_rgba(23,21,18,.06)] motion-safe:animate-rise-in">
            {{ $slot }}
        </main>
    </div>
</body>

</html>
