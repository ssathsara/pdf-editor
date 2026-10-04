import { useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import { useTranslation } from 'react-i18next';
import { ArrowDown, ArrowUp, Download, RotateCcw, RotateCw, Trash2 } from 'lucide-react';
import type { PDFDocumentProxy } from '@/lib/pdf';
import { PdfPage } from '@/components/pdf/PdfPage';
import { IconButton, Button } from '@/components/ui/Button';
import { Badge } from '@/components/ui/Feedback';
import { editorApi, type PageOperation } from '@/services/editor';
import { documentFileUrl } from '@/services/api';
import { formatBytes, formatRelative } from '@/utils/format';
import type { PageSize } from '@/utils/pdfCoordinates';
import { cn } from '@/utils/cn';

/**
 * Page management: queue rotate / move / delete operations, then apply them
 * in one server job (one new version). Disabled while there are unsaved edits,
 * because edits are bound to page positions.
 */
export function PagesPanel({
    pdf,
    pages,
    current,
    onSelect,
    onApply,
    disabledReason,
}: {
    pdf: PDFDocumentProxy;
    pages: PageSize[];
    current: number;
    onSelect: (n: number) => void;
    onApply: (ops: PageOperation[]) => Promise<void>;
    disabledReason: string | null;
}) {
    const { t } = useTranslation();
    // Local preview model: list of original page numbers with pending rotation.
    const [order, setOrder] = useState(() => pages.map((_, i) => ({ original: i + 1, rotation: 0 })));
    const [ops, setOps] = useState<PageOperation[]>([]);
    const [busy, setBusy] = useState(false);
    const width = 104;

    const push = (op: PageOperation, next: typeof order) => {
        setOps((o) => [...o, op]);
        setOrder(next);
    };

    return (
        <div className="flex h-full flex-col">
            {ops.length > 0 && (
                <div className="flex items-center gap-2 border-b border-line bg-accent-soft/60 px-3 py-2 text-[12px]">
                    <span className="flex-1">{t('editor.pending_page_changes', { count: ops.length })}</span>
                    <Button
                        size="sm"
                        variant="ghost"
                        onClick={() => {
                            setOps([]);
                            setOrder(pages.map((_, i) => ({ original: i + 1, rotation: 0 })));
                        }}
                    >
                        {t('app.cancel')}
                    </Button>
                    <Button
                        size="sm"
                        variant="primary"
                        loading={busy}
                        disabled={!!disabledReason}
                        title={disabledReason ?? undefined}
                        onClick={async () => {
                            setBusy(true);
                            try {
                                await onApply(ops);
                                setOps([]);
                            } finally {
                                setBusy(false);
                            }
                        }}
                    >
                        {t('editor.apply')}
                    </Button>
                </div>
            )}
            {disabledReason && <p className="border-b border-line px-3 py-2 text-[11.5px] text-muted">{disabledReason}</p>}
            <ol className="flex-1 space-y-3 overflow-y-auto p-3 scrollbar-thin">
                {order.map((item, index) => {
                    const size = pages[item.original - 1]!;
                    const position = index + 1;
                    return (
                        <li key={`${item.original}-${index}`} className="group">
                            <button
                                type="button"
                                onClick={() => ops.length === 0 && onSelect(position)}
                                aria-label={`${t('viewer.page')} ${position}`}
                                className={cn('mx-auto block rounded-sm ring-2 transition', current === position && ops.length === 0 ? 'ring-accent' : 'ring-transparent hover:ring-line-strong')}
                                style={{ transform: item.rotation ? `rotate(${item.rotation}deg)` : undefined }}
                            >
                                <PdfPage pdf={pdf} pageNumber={item.original} size={size} scale={width / size.width} rotation={0} active textLayer={false} />
                            </button>
                            <div className="mt-1 flex items-center justify-center gap-0.5">
                                <span className="mr-1 text-[11px] tabular-nums text-subtle">{position}</span>
                                <IconButton size="sm" label={t('editor.rotate_left')} onClick={() => push({ type: 'rotate', page: position, angle: -90 }, order.map((o, i) => (i === index ? { ...o, rotation: o.rotation - 90 } : o)))}>
                                    <RotateCcw className="size-3.5" />
                                </IconButton>
                                <IconButton size="sm" label={t('editor.rotate_right')} onClick={() => push({ type: 'rotate', page: position, angle: 90 }, order.map((o, i) => (i === index ? { ...o, rotation: o.rotation + 90 } : o)))}>
                                    <RotateCw className="size-3.5" />
                                </IconButton>
                                <IconButton
                                    size="sm"
                                    label={t('editor.move_up')}
                                    disabled={index === 0}
                                    onClick={() => {
                                        const next = [...order];
                                        [next[index - 1], next[index]] = [next[index]!, next[index - 1]!];
                                        push({ type: 'move', from: position, to: position - 1 }, next);
                                    }}
                                >
                                    <ArrowUp className="size-3.5" />
                                </IconButton>
                                <IconButton
                                    size="sm"
                                    label={t('editor.move_down')}
                                    disabled={index === order.length - 1}
                                    onClick={() => {
                                        const next = [...order];
                                        [next[index + 1], next[index]] = [next[index]!, next[index + 1]!];
                                        push({ type: 'move', from: position, to: position + 1 }, next);
                                    }}
                                >
                                    <ArrowDown className="size-3.5" />
                                </IconButton>
                                <IconButton
                                    size="sm"
                                    label={t('editor.delete_page')}
                                    disabled={order.length <= 1}
                                    className="hover:text-danger"
                                    onClick={() => push({ type: 'delete', page: position }, order.filter((_, i) => i !== index))}
                                >
                                    <Trash2 className="size-3.5" />
                                </IconButton>
                            </div>
                        </li>
                    );
                })}
            </ol>
        </div>
    );
}

export function VersionsPanel({ documentId, canEdit, onRestored }: { documentId: string; canEdit: boolean; onRestored: () => void }) {
    const { t } = useTranslation();
    const versions = useQuery({ queryKey: ['document', documentId, 'versions'], queryFn: () => editorApi.versions(documentId) });

    return (
        <ol className="divide-y divide-line">
            {versions.data?.map((v) => (
                <li key={v.id} className="px-4 py-3 text-[13px]">
                    <div className="flex items-center gap-2">
                        <span className="font-semibold">v{v.number}</span>
                        <Badge tone={v.is_current ? 'accent' : 'neutral'}>{v.is_current ? t('editor.current') : t(`editor.source_${v.source}`, v.source)}</Badge>
                        <span className="ml-auto text-[11.5px] text-subtle">{formatRelative(v.created_at)}</span>
                    </div>
                    <p className="mt-1 text-[12px] text-muted">
                        {v.created_by?.name ?? '—'} · {formatBytes(v.size_bytes)}
                        {v.page_count ? ` · ${t('documents.pages', { count: v.page_count })}` : ''}
                    </p>
                    {v.change_summary && <p className="mt-1 text-[12px]">{v.change_summary}</p>}
                    <div className="mt-2 flex gap-1.5">
                        <Button size="sm" variant="ghost" icon={<Download className="size-3.5" />} onClick={() => window.open(documentFileUrl(documentId, { version: v.id }), '_blank', 'noopener')}>
                            {t('editor.view')}
                        </Button>
                        {canEdit && !v.is_current && (
                            <Button
                                size="sm"
                                variant="ghost"
                                icon={<RotateCcw className="size-3.5" />}
                                onClick={() => void editorApi.restoreVersion(documentId, v.id).then(() => {
                                    void versions.refetch();
                                    onRestored();
                                })}
                            >
                                {t('editor.restore')}
                            </Button>
                        )}
                    </div>
                </li>
            ))}
        </ol>
    );
}
