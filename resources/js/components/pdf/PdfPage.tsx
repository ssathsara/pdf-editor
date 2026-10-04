import { memo, useEffect, useRef, type ReactNode } from 'react';
import type { PDFDocumentProxy } from '@/lib/pdf';
import { screenSize, type PageSize, type ViewRotation } from '@/utils/pdfCoordinates';
import { cn } from '@/utils/cn';

export interface PdfPageProps {
    pdf: PDFDocumentProxy;
    pageNumber: number;
    size: PageSize; // points, displayed orientation
    scale: number;
    rotation: ViewRotation;
    /** Only pages near the viewport render a canvas; the rest are sized placeholders. */
    active: boolean;
    textLayer?: boolean;
    highlight?: string;
    overlay?: ReactNode;
    className?: string;
    label?: string;
}

/** Highlights text-layer spans whose text contains the query (case-insensitive). */
function applyHighlight(container: HTMLElement | null, query: string | undefined): void {
    if (!container) return;
    const needle = query?.trim().toLocaleLowerCase();
    container.querySelectorAll<HTMLElement>(':scope span').forEach((span) => {
        span.classList.toggle('highlight', !!needle && (span.textContent ?? '').toLocaleLowerCase().includes(needle));
    });
}

/**
 * One PDF page. The canvas backing store is sized in device pixels
 * (CSS size × devicePixelRatio) for crisp HiDPI output, and is released as
 * soon as the page scrolls out of the render window to cap memory.
 */
export const PdfPage = memo(function PdfPage({ pdf, pageNumber, size, scale, rotation, active, textLayer = true, highlight, overlay, className, label }: PdfPageProps) {
    const canvasRef = useRef<HTMLCanvasElement>(null);
    const textRef = useRef<HTMLDivElement>(null);
    const css = screenSize(size, scale, rotation);

    useEffect(() => {
        if (!active) return;
        let cancelled = false;
        let renderTask: { cancel: () => void; promise: Promise<unknown> } | null = null;
        let textLayerInstance: { cancel: () => void } | null = null;

        void (async () => {
            let loaded;
            try {
                loaded = await Promise.all([import('@/lib/pdf'), pdf.getPage(pageNumber)]);
            } catch {
                return; // document was destroyed (navigated away / new version loaded)
            }
            const [{ pdfjs }, page] = loaded;
            if (cancelled || !canvasRef.current) return;

            const viewport = page.getViewport({ scale, rotation: (page.rotate + rotation) % 360 });
            const dpr = Math.min(window.devicePixelRatio || 1, 3);
            const canvas = canvasRef.current;
            canvas.width = Math.floor(viewport.width * dpr);
            canvas.height = Math.floor(viewport.height * dpr);

            renderTask = page.render({
                canvas,
                viewport,
                transform: dpr !== 1 ? [dpr, 0, 0, dpr, 0, 0] : undefined,
            });
            try {
                await renderTask.promise;
            } catch {
                return; // cancelled
            }

            if (textLayer && textRef.current && !cancelled) {
                textRef.current.replaceChildren();
                const layer = new pdfjs.TextLayer({
                    textContentSource: page.streamTextContent(),
                    container: textRef.current,
                    viewport,
                });
                textLayerInstance = layer;
                try {
                    await layer.render();
                    applyHighlight(textRef.current, highlight);
                } catch {
                    /* cancelled */
                }
            }
        })();

        return () => {
            cancelled = true;
            renderTask?.cancel();
            textLayerInstance?.cancel();
            // Free the backing store immediately (important for 500-page documents).
            if (canvasRef.current) {
                canvasRef.current.width = 0;
                canvasRef.current.height = 0;
            }
        };
        // `highlight` is applied separately below without re-rendering the canvas.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [pdf, pageNumber, scale, rotation, active, textLayer]);

    useEffect(() => applyHighlight(textRef.current, highlight), [highlight]);

    return (
        <div
            data-page={pageNumber}
            aria-label={label}
            role={label ? 'img' : undefined}
            className={cn('pdf-page relative bg-white shadow-card', className)}
            style={{ width: css.width, height: css.height, ['--total-scale-factor' as string]: scale }}
        >
            {active && <canvas ref={canvasRef} className="absolute inset-0 h-full w-full" aria-hidden="true" />}
            {active && textLayer && <div ref={textRef} className="pdf-text-layer" />}
            {overlay}
        </div>
    );
});
