/**
 * Beach map editor (Alpine.data('mapEditor')): the owner drags buildings and
 * landmarks on the 820 × 460 board, adds or removes them, and pins a unit to
 * each building (one per floor of a bahay kubo). Nothing is saved until
 * "Save the map", which sends the whole layout as one JSON field.
 *
 * Places are HTML buttons over the drawn beach (Alpine can't loop inside SVG),
 * positioned in percentages so the board scales. Arrow keys nudge the selected
 * place (Shift = bigger steps).
 */
const GRID = 5;

export default ({ places = [], units = [], kinds = {}, board }) => ({
    places: places.map((p, i) => ({ ...p, key: `p${p.id ?? i}`, units: { ...(Array.isArray(p.units) ? {} : p.units) } })),
    units,
    kinds,
    board,
    selectedKey: null,
    dragging: null,
    dirty: false,
    nextKey: 1,

    init() {
        window.addEventListener('beforeunload', (event) => {
            if (this.dirty) event.preventDefault();
        });
    },

    get selected() {
        return this.places.find((p) => p.key === this.selectedKey) ?? null;
    },

    get layoutJson() {
        return JSON.stringify(
            this.places.map(({ id, kind, label, x, y, units }) => ({
                id: id ?? null,
                kind,
                label: label?.trim() || null,
                x: Math.round(x),
                y: Math.round(y),
                units,
            })),
        );
    },

    size(place) {
        const kind = this.kinds[place.kind];
        return { w: kind.w, h: kind.h };
    },

    /** Inline position and size, in % of the board; buildings nearer the front stand over those behind. */
    boxStyle(place) {
        const { w, h } = this.size(place);
        return {
            left: `${((place.x - w / 2) / this.board.w) * 100}%`,
            top: `${((place.y - h / 2) / this.board.h) * 100}%`,
            width: `${(w / this.board.w) * 100}%`,
            height: `${(h / this.board.h) * 100}%`,
            zIndex: this.dragging?.place === place ? 1000 : Math.round(place.y + h / 2),
        };
    },

    /**
     * Is palm i (board.palms) clear of every building and its names? Same
     * rule as MapPlace::palmsClearOf(), so the editor shows the palms guests see.
     */
    palmClear(i) {
        const [x, y, scale, , lean] = this.board.palms[i];
        const crownX = x + lean * scale;
        const palm = [crownX - 22 * scale, y - 48 * scale, crownX + 22 * scale, y + 4];
        return !this.places.some((place) => {
            const { w, h } = this.size(place);
            const [left, top, right, bottom] = this.board.labelRoom[place.kind] ?? [6, 6, 6, 6];
            return palm[2] > place.x - w / 2 - left && palm[0] < place.x + w / 2 + right
                && palm[3] > place.y - h / 2 - top && palm[1] < place.y + h / 2 + bottom;
        });
    },

    floors(place) {
        return this.kinds[place.kind].floors;
    },

    unitName(id) {
        return this.units.find((u) => u.id === Number(id))?.name ?? '';
    },

    title(place) {
        return place.label?.trim() || this.kinds[place.kind].name;
    },

    /** "Kubo Uno (upper) · Kubo Dos (ground)" for the board and the list. */
    summary(place) {
        const floors = this.floors(place);
        if (!floors.length) return '';
        const names = floors
            .slice()
            .reverse()
            .filter((f) => place.units[f])
            .map((f) => this.unitName(place.units[f]) + (floors.length > 1 ? (f === 2 ? ' (upper)' : ' (ground)') : ''));
        return names.length ? names.join(' · ') : 'No unit yet';
    },

    /** Where a unit is pinned now, for the dropdown: "on Cottage row, 2nd…". */
    pinnedAt(unitId, except) {
        for (const place of this.places) {
            for (const [floor, id] of Object.entries(place.units)) {
                if (Number(id) === unitId && !(place.key === except.key && Number(floor) === except.floor)) {
                    return this.title(place) + (this.floors(place).length > 1 ? (Number(floor) === 2 ? ', upper' : ', ground') : '');
                }
            }
        }
        return null;
    },

    select(place) {
        this.selectedKey = place?.key ?? null;
    },

    clamp(place) {
        const { w, h } = this.size(place);
        place.x = Math.min(this.board.w - w / 2, Math.max(w / 2, place.x));
        place.y = Math.min(this.board.h - h / 2, Math.max(this.board.shore + h / 2, place.y));
    },

    add(kind) {
        if (this.places.length >= this.board.maxPlaces) return;
        const place = {
            id: null,
            key: `new${this.nextKey++}`,
            kind,
            label: kind === 'landmark' ? 'New landmark' : '',
            x: this.board.w / 2,
            y: (this.board.shore + this.board.h) / 2,
            units: {},
        };
        this.clamp(place);
        this.places.push(place);
        this.select(place);
        this.dirty = true;
        this.$nextTick(() => document.getElementById(`place-${place.key}`)?.focus());
    },

    remove(place) {
        this.places = this.places.filter((p) => p.key !== place.key);
        this.selectedKey = null;
        this.dirty = true;
    },

    /** Pin a unit to a floor; a unit is in one place only, so it leaves its old one. */
    assign(place, floor, value) {
        const id = value ? Number(value) : null;
        if (id) {
            for (const other of this.places) {
                for (const [f, existing] of Object.entries(other.units)) {
                    if (Number(existing) === id) delete other.units[f];
                }
            }
            place.units[floor] = id;
        } else {
            delete place.units[floor];
        }
        this.dirty = true;
    },

    // -- Dragging (mouse, pen and touch) --------------------------------

    pointerDown(event, place) {
        if (event.button !== undefined && event.button !== 0) return;
        this.select(place);
        const rect = this.$refs.board.getBoundingClientRect();
        const scale = this.board.w / rect.width;
        this.dragging = {
            place,
            rect,
            scale,
            dx: place.x - (event.clientX - rect.left) * scale,
            dy: place.y - (event.clientY - rect.top) * scale,
            moved: false,
        };
        event.currentTarget.setPointerCapture?.(event.pointerId);
    },

    pointerMove(event) {
        const drag = this.dragging;
        if (!drag) return;
        const x = (event.clientX - drag.rect.left) * drag.scale + drag.dx;
        const y = (event.clientY - drag.rect.top) * drag.scale + drag.dy;
        drag.place.x = Math.round(x / GRID) * GRID;
        drag.place.y = Math.round(y / GRID) * GRID;
        this.clamp(drag.place);
        drag.moved = true;
        this.dirty = true;
    },

    pointerUp() {
        this.dragging = null;
    },

    nudge(event, place) {
        const step = event.shiftKey ? 20 : GRID;
        const moves = { ArrowLeft: [-step, 0], ArrowRight: [step, 0], ArrowUp: [0, -step], ArrowDown: [0, step] };
        const move = moves[event.key];
        if (!move) return;
        event.preventDefault();
        place.x += move[0];
        place.y += move[1];
        this.clamp(place);
        this.select(place);
        this.dirty = true;
    },

    submit() {
        this.dirty = false;
    },
});
