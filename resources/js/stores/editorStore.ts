import { create } from 'zustand';
import type { EditorObject, SaveStatus, Tool } from '@/types/editor';

const HISTORY_LIMIT = 100;

interface EditorState {
    documentId: string | null;
    baseVersionId: string | null;
    revision: number;
    objects: EditorObject[];
    past: EditorObject[][];
    future: EditorObject[][];
    selectedId: string | null;
    editingId: string | null;
    tool: Tool;
    clipboard: EditorObject | null;
    /** Increments on every committed change; autosave watches it. */
    changeCounter: number;
    savedCounter: number;
    saveStatus: SaveStatus;
    lastSavedAt: string | null;
    toolOptions: { color: string; strokeWidth: number; fontSize: number; fieldType: string; signatureAssetId: string | null };

    load: (documentId: string, baseVersionId: string, revision: number, objects: EditorObject[]) => void;
    setTool: (tool: Tool) => void;
    setToolOption: <K extends keyof EditorState['toolOptions']>(key: K, value: EditorState['toolOptions'][K]) => void;
    select: (id: string | null) => void;
    setEditing: (id: string | null) => void;
    /** Adds an object as one undoable step. */
    add: (object: EditorObject) => void;
    /** Live update without a history entry (e.g. while dragging). */
    preview: (id: string, next: EditorObject) => void;
    /** Commits the current objects as one undoable step, relative to `before`. */
    commit: (before: EditorObject[]) => void;
    update: (id: string, patch: (o: EditorObject) => EditorObject) => void;
    remove: (id: string) => void;
    undo: () => void;
    redo: () => void;
    copy: () => void;
    paste: (newId: string) => void;
    reorder: (id: string, direction: 'front' | 'back') => void;
    markSaving: () => void;
    markSaved: (revision: number, counter: number, at: string) => void;
    markSaveError: (conflict?: boolean) => void;
}

const initialToolOptions = { color: '#1c1c1a', strokeWidth: 2, fontSize: 14, fieldType: 'text', signatureAssetId: null };

export const useEditorStore = create<EditorState>((set, get) => {
    const pushHistory = (before: EditorObject[]) => ({
        past: [...get().past, before].slice(-HISTORY_LIMIT),
        future: [],
        changeCounter: get().changeCounter + 1,
    });

    return {
        documentId: null,
        baseVersionId: null,
        revision: 0,
        objects: [],
        past: [],
        future: [],
        selectedId: null,
        editingId: null,
        tool: 'select',
        clipboard: null,
        changeCounter: 0,
        savedCounter: 0,
        saveStatus: 'idle',
        lastSavedAt: null,
        toolOptions: initialToolOptions,

        load: (documentId, baseVersionId, revision, objects) =>
            set({
                documentId,
                baseVersionId,
                revision,
                objects,
                past: [],
                future: [],
                selectedId: null,
                editingId: null,
                changeCounter: 0,
                savedCounter: 0,
                saveStatus: 'idle',
            }),
        setTool: (tool) => set({ tool, selectedId: tool === 'select' ? get().selectedId : null, editingId: null }),
        setToolOption: (key, value) => set({ toolOptions: { ...get().toolOptions, [key]: value } }),
        select: (id) => set({ selectedId: id, editingId: get().editingId === id ? id : null }),
        setEditing: (id) => {
            const previous = get().editingId;
            if (!previous || previous === id) {
                set({ editingId: id, selectedId: id ?? get().selectedId });
                return;
            }
            // Leaving a text box: drop it if it stayed empty, and count typed
            // text (applied as live previews) as a change so autosave runs.
            const left = get().objects.find((o) => o.id === previous);
            const empty = left?.type === 'text' && !String(left.properties.text ?? '').trim();
            set({
                editingId: id,
                selectedId: id ?? (empty ? null : get().selectedId),
                objects: empty ? get().objects.filter((o) => o.id !== previous) : get().objects,
                changeCounter: get().changeCounter + 1,
            });
        },
        add: (object) => {
            const before = get().objects;
            set({ objects: [...before, object], selectedId: object.id, ...pushHistory(before) });
        },
        preview: (id, next) => set({ objects: get().objects.map((o) => (o.id === id ? next : o)) }),
        commit: (before) => {
            if (before === get().objects) return;
            set(pushHistory(before));
        },
        update: (id, patch) => {
            const before = get().objects;
            set({ objects: before.map((o) => (o.id === id ? patch(o) : o)), ...pushHistory(before) });
        },
        remove: (id) => {
            const before = get().objects;
            set({ objects: before.filter((o) => o.id !== id), selectedId: null, editingId: null, ...pushHistory(before) });
        },
        undo: () => {
            const { past, objects, future, changeCounter } = get();
            const previous = past[past.length - 1];
            if (!previous) return;
            set({ objects: previous, past: past.slice(0, -1), future: [objects, ...future], selectedId: null, editingId: null, changeCounter: changeCounter + 1 });
        },
        redo: () => {
            const { past, objects, future, changeCounter } = get();
            const next = future[0];
            if (!next) return;
            set({ objects: next, past: [...past, objects], future: future.slice(1), selectedId: null, editingId: null, changeCounter: changeCounter + 1 });
        },
        copy: () => {
            const selected = get().objects.find((o) => o.id === get().selectedId);
            if (selected) set({ clipboard: selected });
        },
        paste: (newId) => {
            const source = get().clipboard;
            if (!source) return;
            const offset = 12;
            const shift = (o: EditorObject): EditorObject => {
                const g = o.geometry;
                const moved = { ...o, id: newId, zIndex: Math.max(0, ...get().objects.map((x) => x.zIndex)) + 1 };
                return { ...moved, geometry: { ...g, x: g.x + offset, y: g.y + offset }, properties: shiftProperties(o.properties, offset) };
            };
            get().add(shift(source));
        },
        reorder: (id, direction) => {
            const zs = get().objects.map((o) => o.zIndex);
            const z = direction === 'front' ? Math.max(...zs) + 1 : Math.min(...zs) - 1;
            get().update(id, (o) => ({ ...o, zIndex: z }));
        },
        markSaving: () => set({ saveStatus: 'saving' }),
        markSaved: (revision, counter, at) => set({ revision, savedCounter: counter, saveStatus: 'saved', lastSavedAt: at }),
        markSaveError: (conflict = false) => set({ saveStatus: conflict ? 'conflict' : 'error' }),
    };
});

function shiftProperties(properties: Record<string, unknown>, d: number): Record<string, unknown> {
    const next = { ...properties };
    if (Array.isArray(next.paths)) next.paths = (next.paths as number[][][]).map((p) => p.map(([x, y]) => [x! + d, y! + d]));
    if (Array.isArray(next.points)) next.points = (next.points as number[]).map((v) => v + d);
    if (Array.isArray(next.rects)) next.rects = (next.rects as Array<Record<string, number>>).map((r) => ({ ...r, x: r.x! + d, y: r.y! + d }));
    return next;
}

export function isDirty(state: Pick<EditorState, 'changeCounter' | 'savedCounter'>): boolean {
    return state.changeCounter !== state.savedCounter;
}
