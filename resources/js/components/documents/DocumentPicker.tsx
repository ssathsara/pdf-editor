import { useRef, useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import { useTranslation } from 'react-i18next';
import { ArrowDown, ArrowUp, Upload, X } from 'lucide-react';
import { documentsApi, uploadDocument } from '@/services/documents';
import { useCapabilities } from '@/hooks/useCapabilities';
import { FileIcon } from './FileIcon';
import { Input } from '@/components/ui/Input';
import { Button, IconButton } from '@/components/ui/Button';
import { ProgressBar, Spinner } from '@/components/ui/Feedback';
import { toast } from '@/stores/toastStore';
import { formatBytes } from '@/utils/format';
import { cn } from '@/utils/cn';
import type { DocumentItem, DocumentKind } from '@/types/api';

interface Props {
    kind: DocumentKind | DocumentKind[];
    multiple: boolean;
    selected: DocumentItem[];
    onChange: (docs: DocumentItem[]) => void;
    /** Show reorder controls (merge). */
    orderable?: boolean;
}

/**
 * Choose documents for a tool from the library, or upload new ones in place
 * (uploads go through the normal pipeline and appear in My Documents).
 */
export function DocumentPicker({ kind, multiple, selected, onChange, orderable = false }: Props) {
    const { t } = useTranslation();
    const kinds = Array.isArray(kind) ? kind : [kind];
    const [q, setQ] = useState('');
    const [uploading, setUploading] = useState<{ name: string; progress: number } | null>(null);
    const input = useRef<HTMLInputElement>(null);
    const { data: caps } = useCapabilities();

    const library = useQuery({
        queryKey: ['documents', 'picker', kinds.join(','), q],
        queryFn: () => documentsApi.list({ scope: 'all', q: q || undefined, kind: kinds.length === 1 ? kinds[0] : undefined, per_page: 30, sort: 'updated_at' }),
    });
    const available = (library.data?.items ?? []).filter((d) => kinds.includes(d.kind) && d.status === 'ready');
    const isSelected = (id: string) => selected.some((d) => d.id === id);

    const toggle = (doc: DocumentItem) => {
        if (isSelected(doc.id)) onChange(selected.filter((d) => d.id !== doc.id));
        else onChange(multiple ? [...selected, doc] : [doc]);
    };

    const upload = async (files: FileList) => {
        for (const file of Array.from(files)) {
            setUploading({ name: file.name, progress: 0 });
            try {
                let doc = await uploadDocument(file, {
                    chunkSizeBytes: (caps?.uploads.chunk_size_mb ?? 5) * 1024 * 1024,
                    onProgress: (p) => setUploading({ name: file.name, progress: p }),
                    allowDuplicate: true,
                });
                // Wait for processing (page count) before the tool can use it.
                for (let i = 0; i < 40 && doc.status === 'processing'; i++) {
                    await new Promise((r) => setTimeout(r, 750));
                    doc = await documentsApi.get(doc.id);
                }
                onChange(multiple ? [...selected, doc] : [doc]);
                void library.refetch();
            } catch (e) {
                toast.error(e instanceof Error ? e.message : t('app.unknown_error'));
            }
        }
        setUploading(null);
    };

    const move = (index: number, delta: number) => {
        const next = [...selected];
        const [item] = next.splice(index, 1);
        next.splice(index + delta, 0, item!);
        onChange(next);
    };

    return (
        <div className="grid gap-4 lg:grid-cols-2">
            <section aria-label={t('tools.library')} className="rounded-lg border border-line bg-surface">
                <div className="flex gap-2 border-b border-line p-2">
                    <label htmlFor="picker-q" className="sr-only">
                        {t('documents.filter_placeholder')}
                    </label>
                    <Input id="picker-q" placeholder={t('documents.filter_placeholder')} value={q} onChange={(e) => setQ(e.target.value)} className="h-8" />
                    <Button size="sm" icon={<Upload className="size-4" />} onClick={() => input.current?.click()}>
                        {t('documents.upload')}
                    </Button>
                    <input
                        ref={input}
                        type="file"
                        hidden
                        multiple={multiple}
                        accept={kinds.includes('pdf') ? '.pdf' : '.jpg,.jpeg,.png,.webp'}
                        onChange={(e) => {
                            if (e.target.files?.length) void upload(e.target.files);
                            e.target.value = '';
                        }}
                    />
                </div>
                {uploading && (
                    <div className="border-b border-line px-3 py-2 text-[12px]">
                        <p className="mb-1 truncate">{uploading.name}</p>
                        <ProgressBar value={uploading.progress * 100} label={uploading.name} />
                    </div>
                )}
                <ul className="max-h-80 overflow-y-auto scrollbar-thin" role="listbox" aria-multiselectable={multiple} aria-label={t('tools.library')}>
                    {library.isLoading && (
                        <li className="flex justify-center p-6 text-muted">
                            <Spinner />
                        </li>
                    )}
                    {!library.isLoading && available.length === 0 && <li className="p-6 text-center text-[13px] text-muted">{t('tools.no_documents')}</li>}
                    {available.map((doc) => (
                        <li key={doc.id} role="option" aria-selected={isSelected(doc.id)}>
                            <button type="button" onClick={() => toggle(doc)} className={cn('flex w-full items-center gap-3 px-3 py-2 text-left text-[13px] hover:bg-surface-2', isSelected(doc.id) && 'bg-accent-soft')}>
                                <input type="checkbox" readOnly checked={isSelected(doc.id)} tabIndex={-1} className="size-4 accent-accent" aria-hidden="true" />
                                <FileIcon kind={doc.kind} className="h-7 w-6" />
                                <span className="min-w-0 flex-1 truncate font-medium">{doc.title}</span>
                                <span className="shrink-0 text-[11.5px] text-subtle">
                                    {doc.page_count ? `${doc.page_count} p · ` : ''}
                                    {formatBytes(doc.size_bytes)}
                                </span>
                            </button>
                        </li>
                    ))}
                </ul>
            </section>

            <section aria-label={t('tools.selected')} className="rounded-lg border border-dashed border-line-strong p-3">
                <h3 className="mb-2 text-[12px] font-semibold uppercase tracking-wide text-subtle">
                    {t('tools.selected')} ({selected.length})
                </h3>
                {selected.length === 0 ? (
                    <p className="py-6 text-center text-[13px] text-muted">{multiple ? t('tools.select_many') : t('tools.select_one')}</p>
                ) : (
                    <ol className="space-y-1.5">
                        {selected.map((doc, i) => (
                            <li key={doc.id} className="flex items-center gap-2 rounded-md bg-surface px-2 py-1.5 text-[13px] shadow-card">
                                {orderable && <span className="w-5 text-center text-[11px] tabular-nums text-subtle">{i + 1}</span>}
                                <FileIcon kind={doc.kind} className="h-6 w-5" />
                                <span className="min-w-0 flex-1 truncate">{doc.title}</span>
                                {orderable && (
                                    <>
                                        <IconButton size="sm" label={t('editor.move_up')} disabled={i === 0} onClick={() => move(i, -1)}>
                                            <ArrowUp className="size-3.5" />
                                        </IconButton>
                                        <IconButton size="sm" label={t('editor.move_down')} disabled={i === selected.length - 1} onClick={() => move(i, 1)}>
                                            <ArrowDown className="size-3.5" />
                                        </IconButton>
                                    </>
                                )}
                                <IconButton size="sm" label={t('app.close')} onClick={() => onChange(selected.filter((d) => d.id !== doc.id))}>
                                    <X className="size-3.5" />
                                </IconButton>
                            </li>
                        ))}
                    </ol>
                )}
            </section>
        </div>
    );
}
