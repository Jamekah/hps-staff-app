/*
 * Testing → result entry: unsaved entries survive a lost connection or a reload.
 *
 * Every keystroke writes the entries that differ from what the server last sent to
 * localStorage, under hps.testing.draft:{user}:{session}:{test} (by test) or
 * …:{session}:sheet:{n} (by sheet). After a reload the page offers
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

/**
 * Calls fn(path) for every field (leaf value) in `base`. Entries nest participant → side →
 * field on the by-test page and participant → test → side → field on the by-sheet page;
 * a path is the list of keys down to one value, so both shapes work.
 */
function eachField(base, fn, path = []) {
    for (const key of Object.keys(base ?? {})) {
        const value = base[key];

        if (value !== null && typeof value === 'object') {
            eachField(value, fn, [...path, key]);
        } else {
            fn([...path, key]);
        }
    }
}

function valueAt(entries, path) {
    return path.reduce((node, key) => (node === null || node === undefined ? undefined : node[key]), entries);
}

function setAt(target, path, value) {
    let node = target;

    path.slice(0, -1).forEach((key) => {
        node[key] ??= {};
        node = node[key];
    });

    node[path[path.length - 1]] = value;
}

/** Only the fields of `entries` that differ from `base`, in the same shape. */
function changesFrom(entries, base) {
    const changes = {};
    let count = 0;

    eachField(base, (path) => {
        const value = valueAt(entries, path);

        if (value === undefined || text(value) === text(valueAt(base, path))) {
            return;
        }

        setAt(changes, path, text(value));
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

window.hpsResultDraft = function ({ key, editable, prop = 'entries' }) {
    return {
        /** What the server last sent: the saved values. */
        baseline: {},
        /** A draft found on load and not yet restored or discarded: { savedAt, changes, count }. */
        offer: null,
        /** How many values on screen differ from the saved ones. */
        unsaved: 0,

        init() {
            this.baseline = clone(this.$wire[prop]);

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
            queueMicrotask(() => this.record(this.$wire[prop]));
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

            const entries = clone(this.$wire[prop]);

            eachField(this.offer.changes, (path) => {
                // Never overwrite something typed since the page loaded.
                const current = valueAt(entries, path);

                if (current !== undefined && text(current) === text(valueAt(this.baseline, path))) {
                    setAt(entries, path, valueAt(this.offer.changes, path));
                }
            });

            this.offer = null;
            // Not live: the values reach the server with the next save. Livewire applies them
            // to $wire a little later, so the draft is recorded from `entries` itself.
            this.$wire.$set(prop, entries, false);
            this.record(entries);
        },

        discard() {
            this.offer = null;
            this.record(this.$wire[prop]);
        },

        /**
         * The server saved and re-graded this station. `entries` is what is stored now; `current`
         * (by test only) is what is on screen, which differs where another tester's value was
         * kept: those stay unsaved, and in the draft.
         */
        saved(detail) {
            this.baseline = clone(detail?.entries ?? this.$wire[prop]);
            this.offer = null;
            this.record(detail?.current ?? this.baseline);
        },

        merge(older, newer) {
            const merged = clone(older);

            eachField(newer, (path) => setAt(merged, path, valueAt(newer, path)));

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

/*
 * By sheet: which way the keys move through the grid. Enter always goes down the athlete's
 * column and on to the top of the next athlete's. Tab goes across (the browser's own order)
 * unless the tester switches it to "Down", when it follows the same column order as Enter
 * (Shift+Tab goes back). The choice is a device preference, kept under hps.testing.tabOrder
 * (not a draft, so logging out keeps it).
 */
const TAB_ORDER_KEY = 'hps.testing.tabOrder';

window.hpsSheetKeys = function () {
    return {
        order: 'across',

        init() {
            try {
                this.order = store()?.getItem(TAB_ORDER_KEY) === 'down' ? 'down' : 'across';
            } catch {
                // keep "across"
            }
        },

        setOrder(order) {
            this.order = order === 'down' ? 'down' : 'across';

            try {
                store()?.setItem(TAB_ORDER_KEY, this.order);
            } catch {
                // the switch still works for this visit
            }
        },

        /** Every editable cell, column by column, top to bottom. */
        cells() {
            return [...this.$root.querySelectorAll('input[data-col]:not([disabled])')]
                .sort((a, b) => (a.dataset.col - b.dataset.col) || (a.dataset.row - b.dataset.row));
        },

        /** Moves `step` cells along the column order; false at either end. */
        move(input, step) {
            const cells = this.cells();
            const index = cells.indexOf(input);
            const next = index < 0 ? null : cells[index + step];

            if (!next) {
                return false;
            }

            next.focus();
            next.select();

            return true;
        },

        enter(event) {
            this.move(event.target, 1);
        },

        tab(event) {
            // Past the last cell (or before the first) Tab leaves the grid as usual, e.g. to Save.
            if (this.order === 'down' && this.move(event.target, event.shiftKey ? -1 : 1)) {
                event.preventDefault();
            }
        },
    };
};

/*
 * By test: the "Using By test" guide. Opens by itself the first time a tester uses the page on
 * this device, then only from its button. Kept under hps.testing.byTestGuide:{user}; not a draft,
 * so logging out keeps it. Without localStorage it simply opens on each visit.
 */
window.hpsByTestGuide = function ({ key }) {
    return {
        open: false,

        init() {
            let seen = false;

            try {
                seen = store()?.getItem(key) === '1';
            } catch {
                // treat as not seen
            }

            if (!seen) {
                this.show();
            }
        },

        show() {
            this.open = true;
            this.$nextTick(() => this.$refs.ok.focus());
        },

        close() {
            this.open = false;

            try {
                store()?.setItem(key, '1');
            } catch {
                // it opens again next time
            }

            this.$nextTick(() => this.$refs.trigger.focus({ preventScroll: true }));
        },
    };
};
