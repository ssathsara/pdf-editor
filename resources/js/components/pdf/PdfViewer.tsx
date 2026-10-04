import { forwardRef, useCallback, useEffect, useImperativeHandle, useRef, useState, type ReactNode } from 'react';
import type { PDFDocumentProxy } from '@/lib/pdf';
import { PdfPage } from './PdfPage';
import type { PageSize, ViewRotation } from '@/utils/pdfCoordinates';
import { cn } from '@/utils/cn';

export interface PdfViewerHandle {
    scrollToPage: (page: number, behavior?: ScrollBehavior) => void;
    container: HTMLDivElement | null;
}

interface PdfViewerProps {
    pdf: PDFDocumentProxy;
    pages: PageSize[];
    scale: number;
    rotation: ViewRotation;
    highlight?: string;
    textLayer?: boolean;
    onPageChange?: (page: number) => void;
    renderOverlay?: (pageNumber: number, size: PageSize) => ReactNode;
    className?: string;
    pageLabel?: (page: number) => string;
}

/** Pages rendered around the visible ones; everything else is a lightweight placeholder. */
const RENDER_MARGIN = '150% 0px';

/**
 * Virtualised continuous-scroll viewer. Only pages intersecting the viewport
 * (± 1.5 screens) get a canvas + text layer, so a 500-page PDF keeps only a
 * handful of canvases alive.
 */
export const PdfViewer = forwardRef<PdfViewerHandle, PdfViewerProps>(function PdfViewer(
    { pdf, pages, scale, rotation, highlight, textLayer = true, onPageChange, renderOverlay, className, pageLabel },
    ref,
) {
    const containerRef = useRef<HTMLDivElement>(null);
    const [active, setActive] = useState<Set<number>>(() => new Set([1, 2]));
    const currentRef = useRef(1);

    useImperativeHandle(ref, () => ({
        scrollToPage(page, behavior = 'auto') {
            const el = containerRef.current?.querySelector<HTMLElement>(`[data-page="${page}"]`);
            if (el && containerRef.current) {
                containerRef.current.scrollTo({ top: el.offsetTop - 16, behavior });
            }
        },
        get container() {
            return containerRef.current;
        },
    }));

    // Track which pages are near the viewport.
    useEffect(() => {
        const root = containerRef.current;
        if (!root) return;
        const observer = new IntersectionObserver(
            (entries) => {
                setActive((prev) => {
                    const next = new Set(prev);
                    for (const entry of entries) {
                        const n = Number((entry.target as HTMLElement).dataset.page);
                        if (entry.isIntersecting) next.add(n);
                        else next.delete(n);
                    }
                    return next;
                });
            },
            { root, rootMargin: RENDER_MARGIN },
        );
        root.querySelectorAll('[data-page]').forEach((el) => observer.observe(el));
        return () => observer.disconnect();
    }, [pages.length, scale, rotation]);

    // Current page = the page crossing the upper third of the viewport.
    const onScroll = useCallback(() => {
        const root = containerRef.current;
        if (!root || !onPageChange) return;
        const probe = root.scrollTop + root.clientHeight / 3;
        let current = 1;
        for (const el of Array.from(root.querySelectorAll<HTMLElement>('[data-page]'))) {
            if (el.offsetTop <= probe) current = Number(el.dataset.page);
            else break;
        }
        if (current !== currentRef.current) {
            currentRef.current = current;
            onPageChange(current);
        }
    }, [onPageChange]);

    useEffect(() => {
        const root = containerRef.current;
        if (!root) return;
        let frame = 0;
        const handler = () => {
            cancelAnimationFrame(frame);
            frame = requestAnimationFrame(onScroll);
        };
        root.addEventListener('scroll', handler, { passive: true });
        return () => {
            cancelAnimationFrame(frame);
            root.removeEventListener('scroll', handler);
        };
    }, [onScroll]);

    // Keep the current page anchored when zoom/rotation changes.
    useEffect(() => {
        const root = containerRef.current;
        const el = root?.querySelector<HTMLElement>(`[data-page="${currentRef.current}"]`);
        if (root && el) root.scrollTop = el.offsetTop - 16;
    }, [scale, rotation]);

    return (
        <div ref={containerRef} className={cn('relative h-full overflow-auto bg-canvas scrollbar-thin', className)} tabIndex={0}>
            <div className="flex min-w-fit flex-col items-center gap-4 px-4 py-4 sm:px-6">
                {pages.map((size, index) => {
                    const n = index + 1;
                    return (
                        <PdfPage
                            key={n}
                            pdf={pdf}
                            pageNumber={n}
                            size={size}
                            scale={scale}
                            rotation={rotation}
                            active={active.has(n)}
                            textLayer={textLayer}
                            highlight={highlight}
                            label={pageLabel?.(n)}
                            overlay={renderOverlay?.(n, size)}
                        />
                    );
                })}
            </div>
        </div>
    );
});
