import { useEffect, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { ChevronRight } from 'lucide-react';
import type { PDFDocumentProxy } from '@/lib/pdf';

interface OutlineNode {
    title: string;
    dest: string | unknown[] | null;
    items: OutlineNode[];
}

async function resolvePage(pdf: PDFDocumentProxy, dest: OutlineNode['dest']): Promise<number | null> {
    const explicit = typeof dest === 'string' ? await pdf.getDestination(dest) : dest;
    const ref = explicit?.[0];
    if (ref === undefined || ref === null) return null;
    if (typeof ref === 'number') return ref + 1;
    return (await pdf.getPageIndex(ref as Parameters<PDFDocumentProxy['getPageIndex']>[0])) + 1;
}

function Node({ node, pdf, onNavigate, depth }: { node: OutlineNode; pdf: PDFDocumentProxy; onNavigate: (page: number) => void; depth: number }) {
    const [open, setOpen] = useState(depth === 0);
    return (
        <li>
            <div className="flex items-center" style={{ paddingLeft: depth * 12 }}>
                {node.items.length > 0 ? (
                    <button type="button" aria-expanded={open} aria-label={node.title} onClick={() => setOpen(!open)} className="rounded p-0.5 text-subtle hover:text-ink">
                        <ChevronRight className={`size-3.5 transition-transform ${open ? 'rotate-90' : ''}`} />
                    </button>
                ) : (
                    <span className="w-4.5" />
                )}
                <button
                    type="button"
                    className="min-w-0 flex-1 truncate rounded px-1.5 py-1 text-left text-[13px] hover:bg-surface-2"
                    onClick={() => void resolvePage(pdf, node.dest).then((p) => p && onNavigate(p))}
                >
                    {node.title}
                </button>
            </div>
            {open && node.items.length > 0 && (
                <ul>
                    {node.items.map((child, i) => (
                        <Node key={i} node={child} pdf={pdf} onNavigate={onNavigate} depth={depth + 1} />
                    ))}
                </ul>
            )}
        </li>
    );
}

/** Document bookmarks (PDF outline). */
export function OutlinePanel({ pdf, onNavigate }: { pdf: PDFDocumentProxy; onNavigate: (page: number) => void }) {
    const { t } = useTranslation();
    const [outline, setOutline] = useState<OutlineNode[] | null | undefined>(undefined);

    useEffect(() => {
        void pdf.getOutline().then((o) => setOutline((o as OutlineNode[] | null) ?? null));
    }, [pdf]);

    if (outline === undefined) return null;
    if (!outline?.length) return <p className="px-4 py-6 text-[13px] text-muted">{t('viewer.no_outline')}</p>;

    return (
        <ul className="px-2 py-3">
            {outline.map((node, i) => (
                <Node key={i} node={node} pdf={pdf} onNavigate={onNavigate} depth={0} />
            ))}
        </ul>
    );
}
