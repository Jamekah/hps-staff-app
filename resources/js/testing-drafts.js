/*
 * Testing → result entry: unsaved entries survive a lost connection or a reload.
 *
 * Every keystroke writes the station's entries that differ from what the server last sent to
 * localStorage, under hps.testing.draft:{user}:{session}:{test}. After a reload the page offers
 * to restore them. A successful save (the server's "results-saved" event) clears the draft, and
 * so does logging out (hpsClearTestingDrafts, called from the logout buttons).
 *
 * localStorage can be missing or full (private mode, quota): every access is in try/catch and
 * entry works exactly as before when it fails, just without the safety net.
 */

const DRAFT_PREFIX = 'hps.testing.draft:';

function store() {
    try {
        return window.localStorage ?? null;
    } catch {
        return null;
    }
}

function clone(value) {
    return JSON.parse(JSON.stringify(value ?? {}));
}

function text(value) {
    return value === null || value === undefined ? '' : String(value);
}

/** Calls fn(participant, side, field) for every field the server sent. */
function eachField(base, fn) {
    for (const participant of Object.keys(base ?? {})) {
        for (const side of Object.keys(base[participant] ?? {})) {
            for (const field of Object.keys(base[participant][side] ?? {})) {
                fn(participant, side, field);
            }
        }
    }
}

function valueAt(entries, participant, side, field) {
    return entries?.[participant]?.[side]?.[field];
}

/** Only the fields of `entries` that differ from `base`, in the same shape. */
function changesFrom(entries, base) {
    const changes = {};
    let count = 0;

    eachField(base, (participant, side, field) => {
        const value = valueAt(entries, participant, side, field);

        if (value === undefined || text(value) === text(base[participant][side][field])) {
            return;
        }

        changes[participant] ??= {};
        changes[participant][side] ??= {};
        changes[participant][side][field] = text(value);
        count++;
    });

    return { changes, count };
}

window.hpsClearTestingDrafts = function () {
    const storage = store();

    if (!storage) {
        return;
    }

    try {
        Object.keys(storage)
            .filter((key) => key.startsWith(DRAFT_PREFIX))
            .forEach((key) => storage.removeItem(key));
    } catch {
        // Nothing to do: the draft simply stays on this device.
    }
};

window.hpsResultDraft = function ({ key, editable }) {
    return {
        /** What the server last sent: the saved values. */
        baseline: {},
        /** A draft found on load and not yet restored or discarded: { savedAt, changes, count }. */
        offer: null,
        /** How many values on screen differ from the saved ones. */
        unsaved: 0,

        init() {
            this.baseline = clone(this.$wire.entries);

            const draft = this.read();

            if (!draft) {
                return;
            }

            // Only fields that still exist (a participant may have been removed since).
            const { changes, count } = changesFrom(draft.changes, this.baseline);

            if (count === 0) {
                this.remove();

                return;
            }

            this.offer = { savedAt: draft.savedAt, changes, count };
        },

        get savedAtLabel() {
            if (!this.offer?.savedAt) {
                return '';
            }

            const at = new Date(this.offer.savedAt);
            const time = at.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });

            return at.toDateString() === new Date().toDateString()
                ? time
                : `${at.toLocaleDateString([], { day: 'numeric', month: 'short' })}, ${time}`;
        },

        /** After every keystroke in the station's fields. */
        changed() {
            if (!editable) {
                return;
            }

            // wire:model has updated $wire by the time the event bubbles here; read it a tick
            // later all the same, so the order of listeners never matters.
            queueMicrotask(() => this.record(this.$wire.entries));
        },

        /** Keeps `entries` (what is on screen) as the draft, or drops the draft if nothing differs. */
        record(entries) {
            const { changes, count } = changesFrom(entries, this.baseline);
            this.unsaved = count;

            // While an older draft is still on offer, keep it and lay the new typing on top,
            // so neither is lost before the tester decides.
            const keep = this.offer ? this.merge(this.offer.changes, changes) : changes;

            if (count === 0 && !this.offer) {
                this.remove();
            } else {
                this.write(keep);
            }
        },

        restore() {
            if (!this.offer) {
                return;
            }

            const entries = clone(this.$wire.entries);

            eachField(this.offer.changes, (participant, side, field) => {
                // Never overwrite something typed since the page loaded.
                if (
                    entries?.[participant]?.[side] !== undefined
                    && text(entries[participant][side][field]) === text(valueAt(this.baseline, participant, side, field))
                ) {
                    entries[participant][side][field] = this.offer.changes[participant][side][field];
                }
            });

            this.offer = null;
            // Not live: the values reach the server with the next save. Livewire applies them
            // to $wire a little later, so the draft is recorded from `entries` itself.
            this.$wire.$set('entries', entries, false);
            this.record(entries);
        },

        discard() {
            this.offer = null;
            this.record(this.$wire.entries);
        },

        /** The server saved and re-graded this station. */
        saved(detail) {
            this.baseline = clone(detail?.entries ?? this.$wire.entries);
            this.offer = null;
            this.unsaved = 0;
            this.remove();
        },

        merge(older, newer) {
            const merged = clone(older);

            eachField(newer, (participant, side, field) => {
                merged[participant] ??= {};
                merged[participant][side] ??= {};
                merged[participant][side][field] = newer[participant][side][field];
            });

            return merged;
        },

        read() {
            try {
                const raw = store()?.getItem(key);

                return raw ? JSON.parse(raw) : null;
            } catch {
                return null;
            }
        },

        write(changes) {
            try {
                store()?.setItem(key, JSON.stringify({ savedAt: Date.now(), changes }));
            } catch {
                // Storage full or unavailable: entry carries on without the safety net.
            }
        },

        remove() {
            try {
                store()?.removeItem(key);
            } catch {
                // As above.
            }
        },
    };
};
