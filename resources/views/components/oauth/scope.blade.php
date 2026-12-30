@props(['title', 'detail', 'toggle' => null])
<div class="flex items-center gap-3 border-ink/7 px-3.5 py-3 transition-opacity not-first:border-t has-[input:not(:checked)]:opacity-55">
    <span class="flex size-8 shrink-0 items-center justify-center rounded-md bg-[#f1eee8]">
        <svg class="size-3.75" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{{ $slot }}</svg>
    </span>
    <span class="flex min-w-0 flex-1 flex-col gap-0.5">
        <span class="leading-[1.35]">{{ $title }}</span>
        <span class="text-xs leading-[1.45] text-muted">{{ $detail }}</span>
    </span>
    @if ($toggle)
        <label class="relative h-5 w-8.5 shrink-0 cursor-pointer rounded-full bg-[#c9c4bb] transition-colors has-checked:bg-ink has-focus-visible:outline-2 has-focus-visible:outline-offset-2 has-focus-visible:outline-ink">
            <input type="checkbox" role="switch" name="{{ $toggle }}" value="1" checked form="approve" aria-label="{{ $title }}" class="peer sr-only">
            <span class="absolute top-0.75 left-0.75 size-3.5 rounded-full bg-cream shadow-[0_1px_2px_rgba(0,0,0,.2)] transition-[left] peer-checked:left-4.25"></span>
        </label>
    @else
        <span class="shrink-0 text-[11px] text-muted">Requis</span>
    @endif
</div>
