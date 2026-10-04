import { useEffect, useMemo, useRef, useState, type FormEvent } from 'react';
import { Link, useNavigate, useParams } from 'react-router-dom';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { useTranslation } from 'react-i18next';
import { Download, Lock, LogIn, MessageSquare, PenLine } from 'lucide-react';
import { Logo } from '@/components/layout/Logo';
import { Button } from '@/components/ui/Button';
import { Field, Input } from '@/components/ui/Input';
import { EmptyState, ErrorState, PageLoader } from '@/components/ui/Feedback';
import { PdfViewer } from '@/components/pdf/PdfViewer';
import { usePdfDocument } from '@/hooks/usePdfDocument';
import { sharingApi } from '@/services/sharing';
import { ApiError, buildUrl } from '@/services/api';
import { fitWidthScale } from '@/utils/pdfCoordinates';
import { formatBytes, formatRelative } from '@/utils/format';

function PasswordGate({ token, onUnlocked }: { token: string; onUnlocked: () => void }) {
    const { t } = useTranslation();
    const [password, setPassword] = useState('');
    const [error, setError] = useState<string>();
    const [busy, setBusy] = useState(false);

    const submit = async (e: FormEvent) => {
        e.preventDefault();
        setBusy(true);
        setError(undefined);
        try {
            await sharingApi.unlock(token, password);
            onUnlocked();
        } catch (err) {
            setError(err instanceof ApiError ? (err.fieldError('password') ?? err.message) : t('app.unknown_error'));
        } finally {
            setBusy(false);
        }
    };

    return (
        <form onSubmit={submit} className="mx-auto mt-24 w-full max-w-sm space-y-4 rounded-xl border border-line bg-surface p-6 shadow-card">
            <div className="flex items-center gap-2 text-[15px] font-semibold">
                <Lock className="size-4 text-accent" aria-hidden="true" /> {t('public.protected')}
            </div>
            <Field label={t('auth.password')} error={error}>
                {(p) => <Input {...p} type="password" autoFocus value={password} onChange={(e) => setPassword(e.target.value)} autoComplete="off" />}
            </Field>
            <Button type="submit" variant="primary" className="w-full" loading={busy} disabled={!password}>
                {t('public.unlock')}
            </Button>
        </form>
    );
}

export function PublicSharePage() {
    const { t } = useTranslation();
    const { token = '' } = useParams();
    const navigate = useNavigate();
    const client = useQueryClient();
    const info = useQuery({ queryKey: ['public-link', token], queryFn: () => sharingApi.publicLink(token), retry: false });
    const doc = info.data?.document;
    const fileUrl = buildUrl(`/public/links/${token}/file`);
    const { pdf, error: pdfError } = usePdfDocument(doc?.kind === 'pdf' ? fileUrl : null);
    const container = useRef<HTMLDivElement>(null);
    const [width, setWidth] = useState(0);
    const [claiming, setClaiming] = useState(false);

    useEffect(() => {
        if (doc) document.title = `${doc.title} · DocSpace`;
    }, [doc]);

    useEffect(() => {
        if (!container.current) return;
        const observer = new ResizeObserver(([e]) => e && setWidth(e.contentRect.width));
        observer.observe(container.current);
        return () => observer.disconnect();
    }, [pdf]);

    const pages = useMemo(() => doc?.pages ?? [], [doc]);
    const scale = pages.length && width ? Math.min(1.6, fitWidthScale(pages, width, 0)) : 1;

    const openInApp = async () => {
        setClaiming(true);
        try {
            const res = await sharingApi.claim(token);
            await client.invalidateQueries({ queryKey: ['documents'] });
            navigate(`/app/documents/${res.document_id}`);
        } finally {
            setClaiming(false);
        }
    };

    if (info.isLoading) return <PageLoader />;
    if (info.isError) {
        const status = info.error instanceof ApiError ? info.error.status : 0;
        return (
            <div className="min-h-full bg-bg">
                <header className="flex h-14 items-center px-5">
                    <Logo to="/" />
                </header>
                <EmptyState
                    icon={<Lock className="size-6" />}
                    title={status === 410 ? info.error.message : t('public.not_found')}
                    description={status === 410 ? t('public.ask_owner') : t('public.not_found_hint')}
                />
            </div>
        );
    }

    const data = info.data!;
    const claimable = data.permission !== 'view';

    return (
        <div className="flex h-full flex-col bg-bg">
            <header className="flex h-14 shrink-0 items-center gap-3 border-b border-line bg-surface px-4">
                <Logo to="/" />
                {doc && (
                    <div className="min-w-0 flex-1 border-l border-line pl-3">
                        <h1 className="truncate text-[14px] font-semibold">{doc.title}</h1>
                        <p className="truncate text-[11.5px] text-muted">
                            {t('public.shared_by', { name: doc.owner ?? '—' })} · {formatRelative(doc.updated_at)} · {formatBytes(doc.size_bytes)}
                        </p>
                    </div>
                )}
                <div className="ml-auto flex items-center gap-2">
                    {doc && data.can_download && (
                        <a href={buildUrl(`/public/links/${token}/file`, { disposition: 'attachment' })}>
                            <Button size="sm" icon={<Download className="size-4" />} tabIndex={-1}>
                                <span className="hidden sm:inline">{t('documents.download')}</span>
                            </Button>
                        </a>
                    )}
                    {doc && claimable &&
                        (data.signed_in ? (
                            <Button size="sm" variant="primary" loading={claiming} icon={data.permission === 'edit' ? <PenLine className="size-4" /> : <MessageSquare className="size-4" />} onClick={() => void openInApp()}>
                                {data.permission === 'edit' ? t('public.open_to_edit') : t('public.open_to_comment')}
                            </Button>
                        ) : (
                            <Link to={`/app/login?redirect=${encodeURIComponent(`/s/${token}`)}`}>
                                <Button size="sm" variant="primary" icon={<LogIn className="size-4" />} tabIndex={-1}>
                                    {data.permission === 'edit' ? t('public.sign_in_to_edit') : t('public.sign_in_to_comment')}
                                </Button>
                            </Link>
                        ))}
                </div>
            </header>

            <main ref={container} className="min-h-0 flex-1">
                {data.requires_password ? (
                    <PasswordGate token={token} onUnlocked={() => void info.refetch()} />
                ) : !doc ? null : doc.kind === 'image' ? (
                    <div className="flex h-full items-start justify-center overflow-auto bg-canvas p-6">
                        <img src={fileUrl} alt={doc.title} className="max-w-full shadow-card" />
                    </div>
                ) : doc.kind !== 'pdf' ? (
                    <EmptyState title={t('viewer.not_previewable')} description={data.can_download ? t('public.download_to_view') : undefined} />
                ) : pdfError ? (
                    <ErrorState message={t('viewer.load_failed')} />
                ) : !pdf ? (
                    <PageLoader />
                ) : (
                    <PdfViewer pdf={pdf} pages={pages} scale={scale} rotation={0} pageLabel={(n) => `${t('viewer.page')} ${n}`} />
                )}
            </main>
        </div>
    );
}
