@props(['guideKey', 'sheetsUrl'])

{{--
    "Using By test": when to use this layout and how to share a test with other testers. Opens once
    per tester per device, then from its button (hpsByTestGuide in resources/js/testing-drafts.js).
    Under the form-errors pop-up (z-60), level with sheets.
--}}
<div x-data="hpsByTestGuide({ key: @js($guideKey) })" x-on:keydown.escape.window="open && close()">
    <button type="button" x-ref="trigger" x-on:click="show()" aria-haspopup="dialog"
        class="inline-flex min-h-11 items-center gap-1.5 text-xs font-semibold text-ink-700 underline underline-offset-2 transition hover:text-ink sm:min-h-0">
        <span class="inline-flex size-4 items-center justify-center rounded-full border border-current text-[10px] font-bold no-underline" aria-hidden="true">i</span>
        How to use By test
    </button>

    <div x-show="open" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4"
        role="dialog" aria-modal="true" aria-labelledby="by-test-guide-title">
        <div class="absolute inset-0 bg-ink-900/60" x-on:click="close()"></div>

        <div class="relative flex max-h-[92vh] w-full max-w-md flex-col overflow-hidden rounded-xl border border-ink bg-white shadow-lg">
            <div class="shrink-0 border-b-2 border-ink px-4 py-3">
                <h2 id="by-test-guide-title" class="text-xl font-bold leading-tight tracking-tight text-ink">Using By test</h2>
                <p class="mt-0.5 text-sm text-ink-700">For a tester who stays at one test and enters results as athletes come through.</p>
            </div>

            <ol class="min-h-0 flex-1 list-decimal space-y-2.5 overflow-y-auto py-3 pe-4 ps-9 text-sm text-ink marker:font-semibold">
                <li><span class="font-semibold">Choose your test first.</span> Check its name at the top before you type.</li>
                <li><span class="font-semibold">Enter each result.</span> Leave a trial blank if it was not done. Enter 0 only if the result really was 0.</li>
                <li><span class="font-semibold">Save often,</span> and always before you change to another test.</li>
                <li><span class="font-semibold">Sharing a test?</span> Agree who enters which athletes. Your save changes only what you typed. Other testers’ results show here after you save or reload.</li>
                <li><span class="font-semibold">Same athlete, different result?</span> If another tester saved first, theirs is kept and you are told. Check with them before you replace it.</li>
            </ol>

            <div class="flex shrink-0 flex-wrap items-center justify-between gap-3 border-t border-ink-200 px-4 py-3">
                <a href="{{ $sheetsUrl }}" wire:navigate class="inline-flex min-h-11 items-center text-xs font-semibold text-ink-700 underline underline-offset-2 hover:text-ink sm:min-h-0">Results on paper? Use By sheet</a>
                <button type="button" x-ref="ok" x-on:click="close()"
                    class="inline-flex min-h-11 items-center justify-center rounded-lg bg-accent px-5 text-xs font-semibold uppercase tracking-label text-white transition hover:bg-accent-600 active:bg-accent-700 focus:outline-none focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent sm:min-h-0 sm:py-2.5">
                    Got it
                </button>
            </div>
        </div>
    </div>
</div>
