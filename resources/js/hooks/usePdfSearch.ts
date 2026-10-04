import { useEffect, useRef, useState } from 'react';
import type { PDFDocumentProxy } from '@/lib/pdf';

export interface PageMatch {
    page: number;
    count: number;
}

/**
 * Finds a query across all pages. Page text is extracted once per
 * document (in the PDF.js worker) and cached; searching is incremental so
 * results for early pages appear before the whole document is scanned.
 */
export function usePdfSearch(pdf: PDFDocumentProxy | null, query: string) {
    const cache = useRef<Map<number, string>>(new Map());
    const [matches, setMatches] = useState<PageMatch[]>([]);
    const [searching, setSearching] = useState(false);

    useEffect(() => {
        cache.current = new Map();
    }, [pdf]);

    useEffect(() => {
        const needle = query.trim().toLocaleLowerCase();
        if (!pdf || needle.length < 2) {
            setMatches([]);
            setSearching(false);
            return;
        }
        let cancelled = false;
        setSearching(true);
        setMatches([]);

        const timer = window.setTimeout(async () => {
            const found: PageMatch[] = [];
            for (let n = 1; n <= pdf.numPages && !cancelled; n++) {
                let text = cache.current.get(n);
                if (text === undefined) {
                    const page = await pdf.getPage(n);
                    const content = await page.getTextContent();
                    text = content.items
                        .map((item) => ('str' in item ? item.str : ''))
                        .join(' ')
                        .toLocaleLowerCase();
                    cache.current.set(n, text);
                }
                let count = 0;
                let index = text.indexOf(needle);
                while (index !== -1) {
                    count++;
                    index = text.indexOf(needle, index + needle.length);
                }
                if (count > 0) {
                    found.push({ page: n, count });
                    if (!cancelled) setMatches([...found]);
                }
            }
            if (!cancelled) setSearching(false);
        }, 250);

        return () => {
            cancelled = true;
            window.clearTimeout(timer);
        };
    }, [pdf, query]);

    return { matches, searching, total: matches.reduce((sum, m) => sum + m.count, 0) };
}
