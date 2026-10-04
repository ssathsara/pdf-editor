import type { DocumentKind } from '@/types/api';
import { cn } from '@/utils/cn';

const styles: Record<DocumentKind, { label: string; color: string }> = {
    pdf: { label: 'PDF', color: '#d4412f' },
    docx: { label: 'DOC', color: '#2b6cd4' },
    xlsx: { label: 'XLS', color: '#1d7a46' },
    pptx: { label: 'PPT', color: '#c55a1b' },
    image: { label: 'IMG', color: '#7c4dcc' },
};

/** Compact file-type glyph (no external assets). */
export function FileIcon({ kind, className }: { kind: DocumentKind; className?: string }) {
    const style = styles[kind] ?? styles.pdf;
    return (
        <svg viewBox="0 0 32 40" className={cn('h-10 w-8 shrink-0', className)} aria-hidden="true">
            <path d="M4 1h17l10 10v25a3 3 0 0 1-3 3H4a3 3 0 0 1-3-3V4a3 3 0 0 1 3-3Z" fill="var(--surface)" stroke="var(--line-strong)" />
            <path d="M21 1v7a3 3 0 0 0 3 3h7" fill="none" stroke="var(--line-strong)" />
            <rect x="0" y="22" width="24" height="11" rx="2" fill={style.color} />
            <text x="12" y="30.2" textAnchor="middle" fontSize="7.5" fontWeight="700" fill="#fff" fontFamily="Inter, system-ui, sans-serif">
                {style.label}
            </text>
        </svg>
    );
}
