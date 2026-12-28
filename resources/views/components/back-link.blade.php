@props(['href'])

{{--
    "← Campaigns" and the like, above a page title: the way back up one level. Bold ink with a
    thick arrow so it reads as a control, not a caption. Use it for every back link.
--}}
<a href="{{ $href }}" wire:navigate {{ $attributes->class('group inline-flex min-h-11 max-w-full items-center gap-1.5 text-xs font-bold uppercase tracking-label text-ink transition hover:text-ink-700 sm:min-h-0 sm:py-1') }}>
    <svg class="size-[18px] shrink-0 transition-transform group-hover:-translate-x-0.5" viewBox="0 0 24 24" fill="none" stroke="currentColor"
        stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <path d="M20 12H5M11 5l-7 7 7 7" />
    </svg>
    <span class="truncate underline-offset-4 group-hover:underline">{{ $slot }}</span>
</a>
