import { useEffect } from 'react';
import { useTranslation } from 'react-i18next';
import { Link } from 'react-router-dom';
import { AlertCircle, CheckCircle2, Copy, X } from 'lucide-react';
import { useUploadStore } from '@/stores/uploadStore';
import { useUploader } from '@/hooks/useUploader';
import { ProgressBar, Spinner } from '@/components/ui/Feedback';
import { IconButton } from '@/components/ui/Button';
import { formatBytes } from '@/utils/format';

/** Floating progress panel for uploads in flight (survives navigation). */
export function UploadPanel() {
    const { t } = useTranslation();
    const { uploads, remove, clearFinished } = useUploadStore();
    const { retryAsDuplicate } = useUploader();
    const active = uploads.filter((u) => u.status === 'uploading' || u.status === 'queued').length;
    const allSucceeded = uploads.length > 0 && uploads.every((u) => u.status === 'done');

    // Close automatically a few seconds after everything uploaded successfully.
    useEffect(() => {
        if (!allSucceeded) return;
        const timer = window.setTimeout(clearFinished, 5000);
        return () => window.clearTimeout(timer);
    }, [allSucceeded, clearFinished]);

    if (uploads.length === 0) return null;

    return (
        <section aria-label={t('documents.uploading', { count: uploads.length })} className="fixed bottom-4 left-4 z-40 w-[min(22rem,calc(100%-2rem))] rounded-xl border border-line bg-surface shadow-pop">
            <header className="flex items-center justify-between border-b border-line px-3.5 py-2.5">
                <h2 className="text-[13px] font-semibold">{active > 0 ? t('documents.uploading', { count: active }) : t('app.done')}</h2>
                {active === 0 && (
                    <IconButton label={t('app.close')} size="sm" onClick={clearFinished}>
                        <X className="size-4" />
                    </IconButton>
                )}
            </header>
            <ul className="max-h-72 divide-y divide-line overflow-y-auto scrollbar-thin">
                {uploads.map((u) => (
                    <li key={u.id} className="px-3.5 py-2.5">
                        <div className="flex items-center gap-2 text-[13px]">
                            {u.status === 'done' ? (
                                <CheckCircle2 className="size-4 shrink-0 text-success" aria-hidden="true" />
                            ) : u.status === 'error' ? (
                                <AlertCircle className="size-4 shrink-0 text-danger" aria-hidden="true" />
                            ) : u.status === 'duplicate' ? (
                                <Copy className="size-4 shrink-0 text-warning" aria-hidden="true" />
                            ) : (
                                <Spinner className="size-4 shrink-0 text-accent" />
                            )}
                            {u.status === 'done' && u.documentId ? (
                                <Link to={`/app/documents/${u.documentId}`} className="min-w-0 flex-1 truncate hover:underline">
                                    {u.file.name}
                                </Link>
                            ) : (
                                <span className="min-w-0 flex-1 truncate">{u.file.name}</span>
                            )}
                            <span className="shrink-0 text-[11px] text-subtle">{formatBytes(u.file.size)}</span>
                            {(u.status === 'uploading' || u.status === 'queued') && (
                                <IconButton label={t('app.cancel')} size="sm" onClick={() => u.controller.abort()}>
                                    <X className="size-3.5" />
                                </IconButton>
                            )}
                            {(u.status === 'error' || u.status === 'duplicate') && (
                                <IconButton label={t('app.close')} size="sm" onClick={() => remove(u.id)}>
                                    <X className="size-3.5" />
                                </IconButton>
                            )}
                        </div>
                        {u.status === 'uploading' && (
                            <div className="mt-2">
                                <ProgressBar value={u.progress * 100} label={u.file.name} />
                            </div>
                        )}
                        {u.status === 'error' && <p className="mt-1 text-[12px] text-danger">{u.error}</p>}
                        {u.status === 'duplicate' && (
                            <div className="mt-1 text-[12px] text-muted">
                                {t('documents.upload_duplicate', { name: u.file.name, existing: u.duplicateOf?.title ?? '' })}{' '}
                                <button type="button" className="font-medium text-accent hover:underline" onClick={() => retryAsDuplicate(u)}>
                                    {t('documents.upload_anyway')}
                                </button>
                            </div>
                        )}
                    </li>
                ))}
            </ul>
        </section>
    );
}
