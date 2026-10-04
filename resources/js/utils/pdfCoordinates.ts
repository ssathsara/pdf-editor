/**
 * The editor coordinate contract (docs/PDF_EDITOR.md):
 * stored geometry is in PDF points, origin top-left of the page *as
 * displayed with its own /Rotate applied*. Screen space adds zoom (`scale`,
 * CSS px per point) and an optional extra *view* rotation. Device pixel
 * ratio only affects canvas backing stores and never reaches these values.
 */

export type ViewRotation = 0 | 90 | 180 | 270;

export interface PageSize {
    width: number; // points, displayed orientation
    height: number;
}

export interface Point {
    x: number;
    y: number;
}

export interface Rect {
    x: number;
    y: number;
    width: number;
    height: number;
}

export function normalizeRotation(deg: number): ViewRotation {
    return ((((Math.round(deg / 90) * 90) % 360) + 360) % 360) as ViewRotation;
}

/** CSS size of a page on screen. */
export function screenSize(page: PageSize, scale: number, rotation: ViewRotation): { width: number; height: number } {
    const swap = rotation === 90 || rotation === 270;
    return {
        width: (swap ? page.height : page.width) * scale,
        height: (swap ? page.width : page.height) * scale,
    };
}

export function toScreen(p: Point, page: PageSize, scale: number, rotation: ViewRotation): Point {
    const { width: W, height: H } = page;
    switch (rotation) {
        case 90:
            return { x: (H - p.y) * scale, y: p.x * scale };
        case 180:
            return { x: (W - p.x) * scale, y: (H - p.y) * scale };
        case 270:
            return { x: p.y * scale, y: (W - p.x) * scale };
        default:
            return { x: p.x * scale, y: p.y * scale };
    }
}

export function toPdf(p: Point, page: PageSize, scale: number, rotation: ViewRotation): Point {
    const { width: W, height: H } = page;
    const sx = p.x / scale;
    const sy = p.y / scale;
    switch (rotation) {
        case 90:
            return { x: sy, y: H - sx };
        case 180:
            return { x: W - sx, y: H - sy };
        case 270:
            return { x: W - sy, y: sx };
        default:
            return { x: sx, y: sy };
    }
}

/** Axis-aligned rect in PDF space → rect in screen space. */
export function rectToScreen(r: Rect, page: PageSize, scale: number, rotation: ViewRotation): Rect {
    const a = toScreen({ x: r.x, y: r.y }, page, scale, rotation);
    const b = toScreen({ x: r.x + r.width, y: r.y + r.height }, page, scale, rotation);
    return { x: Math.min(a.x, b.x), y: Math.min(a.y, b.y), width: Math.abs(b.x - a.x), height: Math.abs(b.y - a.y) };
}

/** Axis-aligned rect in screen space → rect in PDF space. */
export function rectToPdf(r: Rect, page: PageSize, scale: number, rotation: ViewRotation): Rect {
    const a = toPdf({ x: r.x, y: r.y }, page, scale, rotation);
    const b = toPdf({ x: r.x + r.width, y: r.y + r.height }, page, scale, rotation);
    return { x: Math.min(a.x, b.x), y: Math.min(a.y, b.y), width: Math.abs(b.x - a.x), height: Math.abs(b.y - a.y) };
}

export function clampRect(r: Rect, page: PageSize): Rect {
    const width = Math.min(r.width, page.width);
    const height = Math.min(r.height, page.height);
    return {
        width,
        height,
        x: Math.max(0, Math.min(r.x, page.width - width)),
        y: Math.max(0, Math.min(r.y, page.height - height)),
    };
}

/** Scale that fits the widest page into `containerWidth` (minus padding). */
export function fitWidthScale(pages: PageSize[], containerWidth: number, rotation: ViewRotation, padding = 48): number {
    const widest = Math.max(1, ...pages.map((p) => screenSize(p, 1, rotation).width));
    return Math.max(0.1, (containerWidth - padding) / widest);
}

export function fitPageScale(page: PageSize, container: { width: number; height: number }, rotation: ViewRotation, padding = 48): number {
    const s = screenSize(page, 1, rotation);
    return Math.max(0.1, Math.min((container.width - padding) / s.width, (container.height - padding) / s.height));
}
