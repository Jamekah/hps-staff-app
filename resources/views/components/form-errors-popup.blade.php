{{--
    The "please check the form" pop-up, in both layouts. resources/js/form-errors.js raises
    "hps-form-errors" when a button press comes back with validation errors; this lists them.
    "OK, show me" closes it and puts the cursor in the first field with an error (each inline
    error list carries data-input-error and follows its field). Above sheets (z-50), so it shows over a form in a sheet too.
--}}
<div x-data="{
        open: false,
        messages: [],
        show(messages) { this.messages = messages; this.open = true; this.$nextTick(() => this.$refs.ok.focus()); },
        close() {
            this.open = false;
            this.$nextTick(() => {
                // A field's error follows the field (or the wrapper holding it). Errors that
                // belong to the whole form (a summary at the top) have no field before them, so
                // the first error that does decides where the cursor goes.
                const pick = 'input:not([type=hidden]):not([disabled]), select:not([disabled]), textarea:not([disabled])';
                const fieldBefore = (error) => {
                    for (let node = error.previousElementSibling, steps = 0; node && steps < 2; node = node.previousElementSibling, steps++) {
                        const field = node.matches(pick) ? node : node.querySelector(pick);
                        if (field) return field;
                    }
                    return null;
                };
                const errors = [...document.querySelectorAll('[data-input-error]')];
                const field = errors.map(fieldBefore).find(Boolean);
                (field ?? errors[0])?.scrollIntoView({ block: 'center', behavior: 'smooth' });
                field?.focus({ preventScroll: true });
            });
        },
    }"
    x-on:hps-form-errors.window="show($event.detail.messages)"
    x-on:keydown.escape.window="open && close()"
    x-show="open" x-cloak
    class="fixed inset-0 z-[60] flex items-center justify-center p-4"
    role="alertdialog" aria-modal="true" aria-labelledby="form-errors-title" aria-describedby="form-errors-list">
    <div class="absolute inset-0 bg-ink-900/60" x-on:click="close()"></div>

    <div class="relative w-full max-w-sm overflow-hidden rounded-xl border border-ink bg-white shadow-lg">
        <div class="border-b-2 border-ink px-4 py-3">
            <h2 id="form-errors-title" class="text-xl font-bold leading-tight tracking-tight text-ink">Please check the form</h2>
            <p class="mt-0.5 text-sm text-ink-700">Fix the following, then try again:</p>
        </div>
        <ul id="form-errors-list" class="max-h-[50vh] space-y-1.5 overflow-y-auto px-4 py-3 text-sm text-ink">
            <template x-for="(message, index) in messages" :key="index">
                <li class="flex gap-2"><span class="mt-1.5 size-1.5 shrink-0 rounded-full bg-accent-600"></span><span x-text="message"></span></li>
            </template>
        </ul>
        <div class="flex justify-end border-t border-ink-200 px-4 py-3">
            <button type="button" x-ref="ok" x-on:click="close()"
                class="inline-flex min-h-11 items-center justify-center rounded-lg bg-accent px-5 text-xs font-semibold uppercase tracking-label text-white transition hover:bg-accent-600 active:bg-accent-700 focus:outline-none focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent sm:min-h-0 sm:py-2.5">
                OK, show me
            </button>
        </div>
    </div>
</div>
