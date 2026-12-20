/*
 * Every form: when a button press comes back with validation errors, show them in a pop-up.
 *
 * The server (App\Livewire\Hooks\ReportsFormErrors) sends the messages as the "formErrors"
 * effect of that response; this turns them into a window event that the pop-up in the layout
 * (x-form-errors-popup) listens for. Inline red messages stay as they are.
 */

function listen(Livewire) {
    Livewire.hook('commit', ({ succeed }) => {
        succeed(({ effects }) => {
            const messages = effects?.formErrors;

            if (Array.isArray(messages) && messages.length > 0) {
                window.dispatchEvent(new CustomEvent('hps-form-errors', { detail: { messages } }));
            }
        });
    });
}

// Livewire's own script may have started before this module runs; hook in either way.
if (window.Livewire) {
    listen(window.Livewire);
} else {
    document.addEventListener('livewire:init', () => listen(window.Livewire), { once: true });
}
