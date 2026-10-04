import { useCallback, useEffect, useRef, useState, type CSSProperties, type PointerEvent as ReactPointerEvent } from 'react';
import { useEditorStore } from '@/stores/editorStore';
import { ObjectView } from './ObjectView';
import { boundsOf, inkHit, toLocal, transformObject, translate } from '@/utils/editorGeometry';
import { rectToPdf, toPdf, type PageSize, type ViewRotation } from '@/utils/pdfCoordinates';
import type { EditorObject, Geometry, ObjectType, Tool } from '@/types/editor';
import { cn } from '@/utils/cn';

type Pt = [number, number];
type Handle = 'nw' | 'n' | 'ne' | 'e' | 'se' | 's' | 'sw' | 'w' | 'rotate';

interface Props {
    page: number;
    size: PageSize;
    scale: number;
    rotation: ViewRotation;
    readOnly: boolean;
    assetUrl: (assetId: string) => string;
}

const MARKUP_TOOLS: Tool[] = ['highlight', 'underline', 'strike'];
const DRAG_CREATE: Partial<Record<Tool, ObjectType>> = { rect: 'rect', ellipse: 'ellipse', whiteout: 'whiteout', field: 'field', line: 'line', arrow: 'arrow', redact: 'redaction' };
const MIN_SIZE = 4;

/** CSS transform placing unrotated page space (0,0)-(W·s,H·s) onto the rotated page box. */
function spaceTransform(size: PageSize, scale: number, rotation: ViewRotation): string | undefined {
    const W = size.width * scale;
    const H = size.height * scale;
    switch (rotation) {
        case 90:
            return `translate(${H}px, 0) rotate(90deg)`;
        case 180:
            return `translate(${W}px, ${H}px) rotate(180deg)`;
        case 270:
            return `translate(0, ${W}px) rotate(270deg)`;
        default:
            return undefined;
    }
}

function containsPoint(o: EditorObject, [x, y]: Pt, tolerance: number): boolean {
    const g = o.geometry;
    const cx = g.x + g.width / 2;
    const cy = g.y + g.height / 2;
    const [lx, ly] = toLocal(x - cx, y - cy, g.rotation);
    return Math.abs(lx) <= g.width / 2 + tolerance && Math.abs(ly) <= g.height / 2 + tolerance;
}

function newId(): string {
    return crypto.randomUUID();
}

export function EditorPageLayer({ page, size, scale, rotation, readOnly, assetUrl }: Props) {
    const layerRef = useRef<HTMLDivElement>(null);
    const objects = useEditorStore((s) => s.objects);
    const tool = useEditorStore((s) => s.tool);
    const selectedId = useEditorStore((s) => s.selectedId);
    const editingId = useEditorStore((s) => s.editingId);
    const options = useEditorStore((s) => s.toolOptions);
    const [draft, setDraft] = useState<EditorObject | null>(null);
    const editBefore = useRef<EditorObject[] | null>(null);
    const gesture = useRef<{ kind: 'create' | 'move' | 'resize' | 'rotate' | 'ink' | 'erase'; start: Pt; before: EditorObject[]; object?: EditorObject; handle?: Handle } | null>(null);

    const pageObjects = objects.filter((o) => o.page === page).sort((a, b) => a.zIndex - b.zIndex);
    const nextZ = () => Math.max(0, ...objects.map((o) => o.zIndex)) + 1;

    const pointFrom = useCallback(
        (clientX: number, clientY: number): Pt => {
            const rect = layerRef.current!.getBoundingClientRect();
            const p = toPdf({ x: clientX - rect.left, y: clientY - rect.top }, size, scale, rotation);
            return [Math.max(0, Math.min(size.width, p.x)), Math.max(0, Math.min(size.height, p.y))];
        },
        [size, scale, rotation],
    );

    const hitTest = (pt: Pt): EditorObject | undefined => [...pageObjects].reverse().find((o) => containsPoint(o, pt, 4 / scale));

    // ---- Text-selection based markup (highlight / underline / strikethrough) ----
    useEffect(() => {
        if (readOnly || !MARKUP_TOOLS.includes(tool)) return;
        const onUp = () => {
            const selection = window.getSelection();
            const pageEl = layerRef.current?.parentElement;
            if (!selection || selection.isCollapsed || !pageEl) return;
            const bounds = pageEl.getBoundingClientRect();
            const rects = Array.from(selection.getRangeAt(0).getClientRects())
                .filter((r) => r.width > 1 && r.height > 1 && r.bottom > bounds.top && r.top < bounds.bottom && r.right > bounds.left && r.left < bounds.right)
                .map((r) => rectToPdf({ x: r.left - bounds.left, y: r.top - bounds.top, width: r.width, height: r.height }, size, scale, rotation));
            if (rects.length === 0) return;
            const all: Pt[] = rects.flatMap((r) => [[r.x, r.y] as Pt, [r.x + r.width, r.y + r.height] as Pt]);
            useEditorStore.getState().add({
                id: newId(),
                page,
                type: tool as ObjectType,
                geometry: boundsOf(all),
                properties: { rects: rects.map((r) => ({ ...r, rotation: 0 })), ...(tool === 'highlight' ? { color: '#facc15', opacity: 0.35 } : { color: tool === 'strike' ? '#dc2626' : '#2563eb' }) },
                zIndex: nextZ(),
            });
            selection.removeAllRanges();
        };
        document.addEventListener('mouseup', onUp);
        return () => document.removeEventListener('mouseup', onUp);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [tool, readOnly, page, size, scale, rotation]);

    const startGesture = (e: ReactPointerEvent, handle?: Handle, target?: EditorObject) => {
        if (readOnly || e.button !== 0) return;
        e.stopPropagation();
        // Suppress the compatibility mousedown's default focus change; otherwise a
        // freshly created text box would lose focus (and be discarded) immediately.
        e.preventDefault();
        if (useEditorStore.getState().editingId) (document.activeElement as HTMLElement | null)?.blur();
        const store = useEditorStore.getState();
        const pt = pointFrom(e.clientX, e.clientY);
        layerRef.current?.setPointerCapture(e.pointerId);

        if (handle && target) {
            gesture.current = { kind: handle === 'rotate' ? 'rotate' : 'resize', start: pt, before: store.objects, object: target, handle };
            return;
        }

        switch (tool) {
            case 'select': {
                const hit = hitTest(pt);
                store.select(hit?.id ?? null);
                if (hit) gesture.current = { kind: 'move', start: pt, before: store.objects, object: hit };
                break;
            }
            case 'text': {
                const hit = hitTest(pt);
                if (hit?.type === 'text') {
                    store.setEditing(hit.id);
                    break;
                }
                const object: EditorObject = {
                    id: newId(),
                    page,
                    type: 'text',
                    geometry: { x: pt[0], y: pt[1], width: 220, height: options.fontSize * 1.2, rotation: 0 },
                    properties: { text: '', fontFamily: 'Helvetica', fontSize: options.fontSize, color: options.color, align: 'left', lineHeight: 1.2 },
                    zIndex: nextZ(),
                };
                store.add(object);
                store.setEditing(object.id);
                break;
            }
            case 'note': {
                store.add({ id: newId(), page, type: 'note', geometry: { x: pt[0], y: pt[1], width: 140, height: 70, rotation: 0 }, properties: { text: '', color: '#fef08a' }, zIndex: nextZ() });
                break;
            }
            case 'signature': {
                if (!options.signatureAssetId) break;
                store.add({ id: newId(), page, type: 'signature', assetId: options.signatureAssetId, geometry: { x: pt[0] - 75, y: pt[1] - 25, width: 150, height: 50, rotation: 0 }, properties: {}, zIndex: nextZ() });
                store.setTool('select');
                break;
            }
            case 'pen':
            case 'marker': {
                const marker = tool === 'marker';
                setDraft({
                    id: newId(),
                    page,
                    type: 'ink',
                    geometry: boundsOf([pt]),
                    properties: { paths: [[pt]], color: marker ? '#facc15' : options.color, strokeWidth: marker ? 12 : options.strokeWidth, opacity: marker ? 0.4 : 1 },
                    zIndex: nextZ(),
                });
                gesture.current = { kind: 'ink', start: pt, before: store.objects };
                break;
            }
            case 'eraser':
                gesture.current = { kind: 'erase', start: pt, before: store.objects };
                eraseAt(pt);
                break;
            default: {
                const type = DRAG_CREATE[tool];
                if (!type) break;
                setDraft({
                    id: newId(),
                    page,
                    type,
                    geometry: { x: pt[0], y: pt[1], width: 0, height: 0, rotation: 0 },
                    properties: defaultProperties(type, options),
                    zIndex: nextZ(),
                });
                gesture.current = { kind: 'create', start: pt, before: store.objects };
            }
        }
    };

    const eraseAt = (pt: Pt) => {
        const store = useEditorStore.getState();
        const hit = store.objects.find((o) => o.page === page && o.type === 'ink' && inkHit(o, pt, 6 / scale));
        if (hit) store.preview(hit.id, { ...hit, page: -1 }); // hidden until commit
    };

    const onPointerMove = (e: ReactPointerEvent) => {
        const g = gesture.current;
        if (!g) return;
        const pt = pointFrom(e.clientX, e.clientY);
        const [dx, dy] = [pt[0] - g.start[0], pt[1] - g.start[1]];
        const store = useEditorStore.getState();

        switch (g.kind) {
            case 'move':
                if (g.object) store.preview(g.object.id, translate(g.object, dx, dy));
                break;
            case 'resize':
                if (g.object && g.handle) store.preview(g.object.id, transformObject(g.object, resize(g.object.geometry, g.handle, dx, dy, e.shiftKey)));
                break;
            case 'rotate': {
                if (!g.object) break;
                const o = g.object.geometry;
                const angle = (Math.atan2(pt[1] - (o.y + o.height / 2), pt[0] - (o.x + o.width / 2)) * 180) / Math.PI + 90;
                const snapped = e.shiftKey ? Math.round(angle / 15) * 15 : Math.round(angle);
                store.preview(g.object.id, { ...g.object, geometry: { ...o, rotation: ((snapped % 360) + 540) % 360 - 180 } });
                break;
            }
            case 'ink':
                setDraft((d) => {
                    if (!d) return d;
                    const path = [...((d.properties.paths as Pt[][])[0] ?? []), pt];
                    return { ...d, geometry: boundsOf(path, ((d.properties.strokeWidth as number) ?? 2) / 2), properties: { ...d.properties, paths: [path] } };
                });
                break;
            case 'erase':
                eraseAt(pt);
                break;
            case 'create':
                setDraft((d) => {
                    if (!d) return d;
                    if (d.type === 'line' || d.type === 'arrow') {
                        const points = [g.start[0], g.start[1], pt[0], pt[1]];
                        return { ...d, geometry: boundsOf([g.start, pt], 2), properties: { ...d.properties, points } };
                    }
                    let w = Math.abs(dx);
                    let h = Math.abs(dy);
                    if (e.shiftKey) w = h = Math.max(w, h);
                    return { ...d, geometry: { x: dx < 0 ? g.start[0] - w : g.start[0], y: dy < 0 ? g.start[1] - h : g.start[1], width: w, height: h, rotation: 0 } };
                });
                break;
        }
    };

    const onPointerUp = () => {
        const g = gesture.current;
        gesture.current = null;
        if (!g) return;
        const store = useEditorStore.getState();

        if (g.kind === 'erase') {
            const erased = store.objects.filter((o) => o.page === -1).map((o) => o.id);
            if (erased.length) {
                useEditorStore.setState({ objects: store.objects.filter((o) => o.page !== -1) });
                store.commit(g.before);
            }
            return;
        }
        if ((g.kind === 'ink' || g.kind === 'create') && draft) {
            const tooSmall = draft.type !== 'ink' && draft.type !== 'line' && draft.type !== 'arrow' && (draft.geometry.width < MIN_SIZE || draft.geometry.height < MIN_SIZE);
            const object = tooSmall ? withDefaultSize(draft) : draft;
            setDraft(null);
            store.add(object);
            if (object.type === 'field' || object.type === 'whiteout') store.setTool('select');
            return;
        }
        store.commit(g.before);
    };

    const onDoubleClick = (e: React.MouseEvent) => {
        if (readOnly) return;
        const store = useEditorStore.getState();
        const pt = pointFrom(e.clientX, e.clientY);
        const hit = hitTest(pt);
        if (hit?.type === 'text' || hit?.type === 'note') {
            store.setEditing(hit.id);
            return;
        }
        if (hit) return;
        // "Edit existing text": cover the original run and place an editable copy on top.
        const span = document
            .elementsFromPoint(e.clientX, e.clientY)
            .find((el) => el.tagName === 'SPAN' && el.closest('.pdf-text-layer') && layerRef.current?.parentElement?.contains(el)) as HTMLElement | undefined;
        if (!span?.textContent?.trim()) return;
        const bounds = layerRef.current!.getBoundingClientRect();
        const r = span.getBoundingClientRect();
        const rect = rectToPdf({ x: r.left - bounds.left, y: r.top - bounds.top, width: r.width, height: r.height }, size, scale, rotation);
        const before = store.objects;
        const fontSize = Math.max(6, Math.round((rect.height / 1.15) * 2) / 2);
        const cover: EditorObject = { id: newId(), page, type: 'whiteout', geometry: { ...rect, x: rect.x - 1, y: rect.y - 1, width: rect.width + 2, height: rect.height + 2, rotation: 0 }, properties: { color: '#ffffff' }, zIndex: nextZ() };
        const text: EditorObject = {
            id: newId(),
            page,
            type: 'text',
            geometry: { x: rect.x, y: rect.y, width: rect.width + 40, height: rect.height, rotation: 0 },
            properties: { text: span.textContent, fontFamily: 'Helvetica', fontSize, color: '#000000', align: 'left', lineHeight: 1.15 },
            zIndex: cover.zIndex + 1,
        };
        useEditorStore.setState({ objects: [...before, cover, text] });
        store.commit(before);
        store.setEditing(text.id);
    };

    const selected = pageObjects.find((o) => o.id === selectedId);
    const passThrough = readOnly || MARKUP_TOOLS.includes(tool);
    const cursor = tool === 'select' ? 'default' : tool === 'text' ? 'text' : tool === 'eraser' ? 'cell' : 'crosshair';

    const space: CSSProperties = {
        position: 'absolute',
        left: 0,
        top: 0,
        width: size.width * scale,
        height: size.height * scale,
        transform: spaceTransform(size, scale, rotation),
        transformOrigin: '0 0',
    };

    return (
        <div
            ref={layerRef}
            className={cn('absolute inset-0 z-3 touch-none select-none', passThrough && 'pointer-events-none')}
            style={{ cursor }}
            onPointerDown={(e) => startGesture(e)}
            onPointerMove={onPointerMove}
            onPointerUp={onPointerUp}
            onPointerCancel={onPointerUp}
            onDoubleClick={onDoubleClick}
            data-editor-page={page}
        >
            <div style={space}>
                {pageObjects.map((o) => (
                    <ObjectView
                        key={o.id}
                        object={o}
                        scale={scale}
                        assetUrl={assetUrl}
                        editing={editingId === o.id && (o.type === 'text' || o.type === 'note')}
                        onTextChange={(text, height) => {
                            const store = useEditorStore.getState();
                            const current = store.objects.find((x) => x.id === o.id);
                            if (!current) return;
                            editBefore.current ??= store.objects;
                            // Live preview while typing; one undo step is committed on blur.
                            store.preview(o.id, {
                                ...current,
                                properties: { ...current.properties, text },
                                geometry: { ...current.geometry, height: Math.max(height, ((current.properties.fontSize as number) ?? 12) * 1.2) },
                            });
                        }}
                        onTextBlur={() => {
                            const store = useEditorStore.getState();
                            if (editBefore.current) store.commit(editBefore.current);
                            editBefore.current = null;
                            // setEditing also drops the box if it was left empty.
                            if (store.editingId === o.id) store.setEditing(null);
                        }}
                    />
                ))}
                {draft && <ObjectView object={draft} scale={scale} assetUrl={assetUrl} editing={false} />}
                {selected && !readOnly && tool === 'select' && editingId !== selected.id && <SelectionFrame object={selected} scale={scale} onHandle={(e, h) => startGesture(e, h, selected)} />}
            </div>
        </div>
    );
}

function SelectionFrame({ object, scale, onHandle }: { object: EditorObject; scale: number; onHandle: (e: ReactPointerEvent, handle: Handle) => void }) {
    const g = object.geometry;
    const handles: Array<[Handle, string, string]> = [
        ['nw', '0%', '0%'],
        ['n', '50%', '0%'],
        ['ne', '100%', '0%'],
        ['e', '100%', '50%'],
        ['se', '100%', '100%'],
        ['s', '50%', '100%'],
        ['sw', '0%', '100%'],
        ['w', '0%', '50%'],
    ];
    const cursors: Record<string, string> = { nw: 'nwse-resize', se: 'nwse-resize', ne: 'nesw-resize', sw: 'nesw-resize', n: 'ns-resize', s: 'ns-resize', e: 'ew-resize', w: 'ew-resize' };
    const resizable = !['highlight', 'underline', 'strike'].includes(object.type);

    return (
        <div
            className="pointer-events-none absolute outline outline-[1.5px] outline-accent"
            style={{ left: g.x * scale, top: g.y * scale, width: g.width * scale, height: g.height * scale, transform: g.rotation ? `rotate(${g.rotation}deg)` : undefined }}
        >
            {resizable &&
                handles.map(([h, left, top]) => (
                    <span
                        key={h}
                        role="presentation"
                        onPointerDown={(e) => onHandle(e, h)}
                        className="pointer-events-auto absolute size-2.5 -translate-x-1/2 -translate-y-1/2 rounded-[2px] border border-accent bg-white"
                        style={{ left, top, cursor: cursors[h] }}
                    />
                ))}
            {resizable && (
                <span
                    role="presentation"
                    title="Rotate (Shift snaps to 15°)"
                    onPointerDown={(e) => onHandle(e, 'rotate')}
                    className="pointer-events-auto absolute left-1/2 top-0 size-3 -translate-x-1/2 -translate-y-[22px] cursor-grab rounded-full border border-accent bg-white"
                />
            )}
        </div>
    );
}

function resize(g: Geometry, handle: Handle, dx: number, dy: number, keepRatio: boolean): Geometry {
    // Work in the object's local axes so rotated objects resize along their own edges.
    const [lx, ly] = toLocal(dx, dy, g.rotation);
    let { x, y, width, height } = g;
    if (handle.includes('e')) width = Math.max(MIN_SIZE, g.width + lx);
    if (handle.includes('s')) height = Math.max(MIN_SIZE, g.height + ly);
    if (handle.includes('w')) {
        width = Math.max(MIN_SIZE, g.width - lx);
        x = g.x + (g.width - width);
    }
    if (handle.includes('n')) {
        height = Math.max(MIN_SIZE, g.height - ly);
        y = g.y + (g.height - height);
    }
    if (keepRatio && g.width > 0 && g.height > 0 && handle.length === 2) {
        const ratio = g.width / g.height;
        if (width / height > ratio) width = height * ratio;
        else height = width / ratio;
        if (handle.includes('w')) x = g.x + g.width - width;
        if (handle.includes('n')) y = g.y + g.height - height;
    }
    return { ...g, x, y, width, height };
}

function defaultProperties(type: ObjectType, options: { color: string; strokeWidth: number; fieldType: string }): Record<string, unknown> {
    switch (type) {
        case 'rect':
        case 'ellipse':
            return { stroke: options.color, strokeWidth: options.strokeWidth, fill: null };
        case 'line':
        case 'arrow':
            return { stroke: options.color, strokeWidth: options.strokeWidth, points: [0, 0, 0, 0] };
        case 'whiteout':
            return { color: '#ffffff' };
        case 'field':
            return { fieldType: options.fieldType, label: options.fieldType === 'signature' ? 'Signature' : options.fieldType === 'date' ? 'Date' : 'Text', name: `field_${Date.now().toString(36)}`, required: false, value: '' };
        default:
            return {};
    }
}

function withDefaultSize(o: EditorObject): EditorObject {
    const defaults: Partial<Record<ObjectType, [number, number]>> = { field: [160, 22], whiteout: [120, 20], rect: [100, 60], ellipse: [80, 80] };
    const [w, h] = defaults[o.type] ?? [80, 40];
    const size = o.type === 'field' && o.properties.fieldType === 'checkbox' ? [16, 16] : [w, h];
    return { ...o, geometry: { ...o.geometry, width: size[0]!, height: size[1]! } };
}
