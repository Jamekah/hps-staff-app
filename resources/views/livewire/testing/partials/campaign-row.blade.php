<a wire:key="campaign-{{ $campaign->id }}" href="{{ route('testing.campaigns.show', $campaign) }}" wire:navigate
    class="hps-row flex min-h-11 items-center justify-between gap-3 p-3.5 transition first:border-t-0 hover:bg-ink-100">
    <span class="min-w-0">
        <span class="block truncate text-[13px] font-semibold text-ink">{{ $campaign->name }}</span>
        <span class="block truncate text-xs text-ink-600">
            {{ $campaign->team->name }}@if ($campaign->team->trashed()) (archived)@endif
            · {{ $campaign->tests_count }} {{ Str::plural('test', $campaign->tests_count) }}
        </span>
    </span>
    <span class="shrink-0 text-end text-xs font-semibold text-ink-700">
        {{ $campaign->sessions_count }} {{ Str::plural('session', $campaign->sessions_count) }}
    </span>
</a>
