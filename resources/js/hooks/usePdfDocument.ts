import { useEffect, useState } from 'react';
import type { PDFDocumentProxy } from '@/lib/pdf';

interface State {
    pdf: PDFDocumentProxy | null;
    loading: boolean;
    error: Error | null;
    progress: number;
}

/**
 * Loads a PDF with PDF.js (in its worker). Only the document structure is
 * parsed up front; pages are fetched/rendered on demand by the viewer.
 */
export function usePdfDocument(url: string | null): State {
    const [state, setState] = useState<State>({ pdf: null, loading: !!url, error: null, progress: 0 });

    useEffect(() => {
        if (!url) return;
        let cancelled = false;
        let destroy: (() => Promise<void>) | null = null;
        setState({ pdf: null, loading: true, error: null, progress: 0 });

        void import('@/lib/pdf').then(({ pdfjs }) => {
            if (cancelled) return;
            const loadingTask = pdfjs.getDocument({ url, withCredentials: true, enableXfa: false });
            destroy = () => loadingTask.destroy();
            loadingTask.onProgress = ({ loaded, total }: { loaded: number; total: number }) => {
                if (!cancelled && total) setState((s) => ({ ...s, progress: loaded / total }));
            };
            loadingTask.promise.then(
                (pdf) => {
                    if (!cancelled) setState({ pdf, loading: false, error: null, progress: 1 });
                },
                (error: Error) => {
                    if (!cancelled) setState({ pdf: null, loading: false, error, progress: 0 });
                },
            );
        });

        return () => {
            cancelled = true;
            void destroy?.();
        };
    }, [url]);

    return state;
}
