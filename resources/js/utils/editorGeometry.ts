import type { EditorObject, Geometry } from '@/types/editor';

type Pt = [number, number];

export function boundsOf(points: Pt[], pad = 0): Geometry {
    const xs = points.map((p) => p[0]);
    const ys = points.map((p) => p[1]);
    const minX = Math.min(...xs) - pad;
    const minY = Math.min(...ys) - pad;
    return {
        x: minX,
        y: minY,
        width: Math.max(1, Math.max(...xs) + pad - minX),
        height: Math.max(1, Math.max(...ys) + pad - minY),
        rotation: 0,
    };
}

/**
 * Moves/resizes an object to `next` geometry. Types whose properties hold
 * absolute PDF coordinates (ink paths, line endpoints, markup rects) are
 * remapped from the old box to the new one, so the server renders exactly
 * what the user sees.
 */
export function transformObject(object: EditorObject, next: Geometry): EditorObject {
    const prev = object.geometry;
    const sx = prev.width > 0 ? next.width / prev.width : 1;
    const sy = prev.height > 0 ? next.height / prev.height : 1;
    const map = ([x, y]: Pt): Pt => [next.x + (x - prev.x) * sx, next.y + (y - prev.y) * sy];
    const properties = { ...object.properties };

    if (Array.isArray(properties.paths)) {
        properties.paths = (properties.paths as Pt[][]).map((path) => path.map(map));
    }
    if (Array.isArray(properties.points) && properties.points.length === 4) {
        const [x1, y1, x2, y2] = properties.points as number[];
        const a = map([x1!, y1!]);
        const b = map([x2!, y2!]);
        properties.points = [a[0], a[1], b[0], b[1]];
    }
    if (Array.isArray(properties.rects)) {
        properties.rects = (properties.rects as Geometry[]).map((r) => {
            const [x, y] = map([r.x, r.y]);
            return { ...r, x, y, width: r.width * sx, height: r.height * sy };
        });
    }

    return { ...object, geometry: next, properties };
}

export function translate(object: EditorObject, dx: number, dy: number): EditorObject {
    return transformObject(object, { ...object.geometry, x: object.geometry.x + dx, y: object.geometry.y + dy });
}

/** Distance from point to segment (for the eraser hit-test). */
function segmentDistance(p: Pt, a: Pt, b: Pt): number {
    const dx = b[0] - a[0];
    const dy = b[1] - a[1];
    const len = dx * dx + dy * dy;
    const t = len === 0 ? 0 : Math.max(0, Math.min(1, ((p[0] - a[0]) * dx + (p[1] - a[1]) * dy) / len));
    return Math.hypot(p[0] - (a[0] + t * dx), p[1] - (a[1] + t * dy));
}

export function inkHit(object: EditorObject, point: Pt, tolerance: number): boolean {
    const paths = (object.properties.paths as Pt[][] | undefined) ?? [];
    return paths.some((path) => path.some((pt, i) => (i === 0 ? Math.hypot(pt[0] - point[0], pt[1] - point[1]) <= tolerance : segmentDistance(point, path[i - 1]!, pt) <= tolerance)));
}

/** Rotate a vector by -deg (screen-clockwise object rotation → object-local axes). */
export function toLocal(dx: number, dy: number, deg: number): Pt {
    const r = (-deg * Math.PI) / 180;
    return [dx * Math.cos(r) - dy * Math.sin(r), dx * Math.sin(r) + dy * Math.cos(r)];
}
