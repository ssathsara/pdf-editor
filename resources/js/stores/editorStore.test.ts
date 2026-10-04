import { beforeEach, describe, expect, it } from 'vitest';
import { isDirty, useEditorStore } from './editorStore';
import { transformObject } from '@/utils/editorGeometry';
import type { EditorObject } from '@/types/editor';

const text = (id: string, x = 10): EditorObject => ({
    id,
    page: 1,
    type: 'text',
    geometry: { x, y: 20, width: 100, height: 20, rotation: 0 },
    properties: { text: id },
    zIndex: 1,
});

describe('editorStore', () => {
    beforeEach(() => useEditorStore.getState().load('doc', 'v1', 0, []));

    it('adds, undoes and redoes', () => {
        const s = useEditorStore.getState;
        s().add(text('a'));
        s().add(text('b'));
        expect(s().objects.map((o) => o.id)).toEqual(['a', 'b']);
        s().undo();
        expect(s().objects.map((o) => o.id)).toEqual(['a']);
        s().redo();
        expect(s().objects.map((o) => o.id)).toEqual(['a', 'b']);
    });

    it('drag previews do not create history until committed', () => {
        const s = useEditorStore.getState;
        s().add(text('a'));
        const before = s().objects;
        for (let x = 11; x < 60; x++) s().preview('a', text('a', x));
        expect(s().past).toHaveLength(1);
        s().commit(before);
        expect(s().past).toHaveLength(2);
        s().undo();
        expect(s().objects[0]!.geometry.x).toBe(10);
    });

    it('a new change clears the redo stack', () => {
        const s = useEditorStore.getState;
        s().add(text('a'));
        s().undo();
        s().add(text('b'));
        expect(s().future).toHaveLength(0);
    });

    it('leaving an empty text box removes it; leaving a filled one keeps it and marks a change', () => {
        const s = useEditorStore.getState;
        s().add({ ...text('empty'), properties: { text: '' } });
        s().setEditing('empty');
        s().setEditing(null);
        expect(s().objects.find((o) => o.id === 'empty')).toBeUndefined();

        s().add({ ...text('typed'), properties: { text: '' } });
        s().setEditing('typed');
        s().preview('typed', { ...text('typed'), properties: { text: 'Hello' } });
        const counter = s().changeCounter;
        s().setEditing(null);
        expect(s().objects.find((o) => o.id === 'typed')?.properties.text).toBe('Hello');
        expect(s().changeCounter).toBe(counter + 1);
    });

    it('tracks dirtiness against the last saved change', () => {
        const s = useEditorStore.getState;
        s().add(text('a'));
        expect(isDirty(s())).toBe(true);
        s().markSaved(1, s().changeCounter, new Date().toISOString());
        expect(isDirty(s())).toBe(false);
    });

    it('copy/paste offsets the pasted object and keeps absolute coordinates consistent', () => {
        const s = useEditorStore.getState;
        s().add({ id: 'ink', page: 1, type: 'ink', geometry: { x: 0, y: 0, width: 10, height: 10, rotation: 0 }, properties: { paths: [[[0, 0], [10, 10]]] }, zIndex: 1 });
        s().copy();
        s().paste('ink2');
        const pasted = s().objects.find((o) => o.id === 'ink2')!;
        expect(pasted.geometry.x).toBe(12);
        expect(pasted.properties.paths).toEqual([[[12, 12], [22, 22]]]);
    });
});

describe('transformObject', () => {
    it('remaps ink, line and markup coordinates when an object is moved and scaled', () => {
        const ink: EditorObject = {
            id: 'i',
            page: 1,
            type: 'ink',
            geometry: { x: 0, y: 0, width: 10, height: 10, rotation: 0 },
            properties: { paths: [[[0, 0], [10, 10]]], points: [0, 0, 10, 10], rects: [{ x: 0, y: 0, width: 10, height: 5 }] },
            zIndex: 0,
        };
        const moved = transformObject(ink, { x: 100, y: 50, width: 20, height: 10, rotation: 0 });
        expect(moved.properties.paths).toEqual([[[100, 50], [120, 60]]]);
        expect(moved.properties.points).toEqual([100, 50, 120, 60]);
        expect(moved.properties.rects).toEqual([{ x: 100, y: 50, width: 20, height: 5 }]);
    });
});
