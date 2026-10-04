import { describe, expect, it } from 'vitest';
import { clampRect, fitWidthScale, normalizeRotation, rectToPdf, rectToScreen, screenSize, toPdf, toScreen, type ViewRotation } from './pdfCoordinates';

const page = { width: 600, height: 800 };
const rotations: ViewRotation[] = [0, 90, 180, 270];

describe('pdfCoordinates', () => {
    it.each(rotations)('round-trips points at rotation %i and any zoom', (rotation) => {
        for (const scale of [0.5, 1, 1.37, 3]) {
            const p = { x: 123.4, y: 567.8 };
            const back = toPdf(toScreen(p, page, scale, rotation), page, scale, rotation);
            expect(back.x).toBeCloseTo(p.x, 6);
            expect(back.y).toBeCloseTo(p.y, 6);
        }
    });

    it('maps the top-left corner of the page for each rotation', () => {
        expect(toScreen({ x: 0, y: 0 }, page, 1, 0)).toEqual({ x: 0, y: 0 });
        // Rotated 90° clockwise: the page's top-left ends up top-right.
        expect(toScreen({ x: 0, y: 0 }, page, 1, 90)).toEqual({ x: 800, y: 0 });
        expect(toScreen({ x: 0, y: 0 }, page, 1, 180)).toEqual({ x: 600, y: 800 });
        expect(toScreen({ x: 0, y: 0 }, page, 1, 270)).toEqual({ x: 0, y: 600 });
    });

    it('swaps screen dimensions for quarter turns', () => {
        expect(screenSize(page, 2, 0)).toEqual({ width: 1200, height: 1600 });
        expect(screenSize(page, 2, 90)).toEqual({ width: 1600, height: 1200 });
    });

    it.each(rotations)('round-trips rects at rotation %i', (rotation) => {
        const r = { x: 50, y: 60, width: 200, height: 40 };
        const back = rectToPdf(rectToScreen(r, page, 1.5, rotation), page, 1.5, rotation);
        expect(back.x).toBeCloseTo(r.x);
        expect(back.y).toBeCloseTo(r.y);
        expect(back.width).toBeCloseTo(r.width);
        expect(back.height).toBeCloseTo(r.height);
    });

    it('stored geometry is independent of zoom', () => {
        const screenAt1 = rectToScreen({ x: 10, y: 10, width: 100, height: 50 }, page, 1, 0);
        const screenAt2 = rectToScreen({ x: 10, y: 10, width: 100, height: 50 }, page, 2, 0);
        expect(rectToPdf(screenAt1, page, 1, 0)).toEqual(rectToPdf(screenAt2, page, 2, 0));
    });

    it('clamps rects inside the page', () => {
        expect(clampRect({ x: 580, y: -5, width: 50, height: 20 }, page)).toEqual({ x: 550, y: 0, width: 50, height: 20 });
    });

    it('normalizes rotation angles', () => {
        expect(normalizeRotation(-90)).toBe(270);
        expect(normalizeRotation(450)).toBe(90);
    });

    it('fit width uses the widest page', () => {
        expect(fitWidthScale([page, { width: 1200, height: 800 }], 1248, 0)).toBeCloseTo(1);
    });
});
