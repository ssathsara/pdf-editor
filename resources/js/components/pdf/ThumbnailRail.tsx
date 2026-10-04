import { useEffect, useRef, useState } from 'react';
import type { PDFDocumentProxy } from '@/lib/pdf';
import { PdfPage } from './PdfPage';
import type { PageSize } from '@/utils/pdfCoordinates';
import { cn } from '@/utils/cn';

const THUMB_WIDTH = 132;

/** Lazily rendered page thumbnails; clicking navigates the main viewer. */
export function ThumbnailRail({ pdf, pages, current, onSelect, label }: { pdf: PDFDocumentProxy; pages: PageSize[]; current: number; onSelect: (page: number) => void; label: (n: number) => string }) {
    const rootRef = useRef<HTMLDivElement>(null);
    const [visible, setVisible] = useState<Set<number>>(() => new Set([1, 2, 3, 4]));

    useEffect(() => {
        const root = rootRef.current;
        if (!root) return;
        const observer = new IntersectionObserver(
            (entries) =>
                setVisible((prev) => {
                    const next = new Set(prev);
                    entries.forEach((e) => {
                        const n = Number((e.target as HTMLElement).dataset.thumb);
                        if (e.isIntersecting) next.add(n);
                        else next.delete(n);
                    });
                    return next;
                }),
            { root, rootMargin: '200px 0px' },
        );
        root.querySelectorAll('[data-thumb]').forEach((el) => observer.observe(el));
        return () => observer.disconnect();
    }, [pages.length]);

    // Keep the current page's thumbnail in view.
    useEffect(() => {
        rootRef.current?.querySelector(`[data-thumb="${current}"]`)?.scrollIntoView({ block: 'nearest' });
    }, [current]);

    return (
        <div ref={rootRef} className="h-full overflow-y-auto px-3 py-3 scrollbar-thin">
            <ol className="flex flex-col items-center gap-3">
                {pages.map((size, i) => {
                    const n = i + 1;
                    return (
                        <li key={n} data-thumb={n}>
                            <button
                                type="button"
                                onClick={() => onSelect(n)}
                                aria-label={label(n)}
                                aria-current={current === n ? 'page' : undefined}
                                className={cn('block rounded-sm outline-offset-2 ring-2 transition', current === n ? 'ring-accent' : 'ring-transparent hover:ring-line-strong')}
                            >
                                <PdfPage pdf={pdf} pageNumber={n} size={size} scale={THUMB_WIDTH / size.width} rotation={0} active={visible.has(n)} textLayer={false} />
                            </button>
                            <p className={cn('mt-1 text-center text-[11px] tabular-nums', current === n ? 'font-semibold text-accent' : 'text-subtle')}>{n}</p>
                        </li>
                    );
                })}
            </ol>
        </div>
    );
}
