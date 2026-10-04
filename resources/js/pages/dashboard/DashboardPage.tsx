import { useEffect, useRef } from 'react';
import { Link } from 'react-router-dom';
import { useQuery } from '@tanstack/react-query';
import { useTranslation } from 'react-i18next';
import { CheckCircle2, ClipboardCheck, FileSignature, FileStack, HardDrive, MessageSquare, Share2, Sparkles, Upload } from 'lucide-react';
import { api } from '@/services/api';
import { useCurrentUser } from '@/hooks/useAuth';
import { useUploader } from '@/hooks/useUploader';
import { useDocumentActions } from '@/components/documents/useDocumentActions';
import { DocumentGrid } from '@/components/documents/DocumentCollection';
import { Button } from '@/components/ui/Button';
import { EmptyState, ErrorState, ProgressBar, Skeleton } from '@/components/ui/Feedback';
import { Avatar } from '@/components/ui/Avatar';
import { ActivityText } from '@/components/documents/ActivityText';
import { OnboardingChecklist } from './OnboardingChecklist';
import { formatBytes, formatNumber, formatRelative, percent } from '@/utils/format';
import type { ActivityEntry, DocumentItem } from '@/types/api';

interface DashboardData {
    stats: {
        total_documents: number;
        storage: { used: number; limit: number | null };
        documents_shared: number;
        pending_signatures: number;
        pending_approvals: number;
        ai_usage: { used: number; limit: number | null };
    };
    recent_documents: DocumentItem[];
    recently_shared: DocumentItem[];
    pending_actions: {
        signatures: Array<{ id: string; title: string; document_id: string; expires_at: string | null }>;
        approvals: Array<{ id: string; step: string; type: string; document_id: string; title: string; due_at: string | null }>;
    };
    recent_signature_requests: Array<{ id: string; title: string; status: string; document_id: string; updated_at: string }>;
    recent_comments: Array<{ id: string; body: string; page_number: number | null; user: { id: string; name: string } | null; document: { id: string; title: string } | null; created_at: string }>;
    recent_activity: ActivityEntry[];
}

function Stat({ icon, label, value, footer }: { icon: React.ReactNode; label: string; value: string; footer?: React.ReactNode }) {
    return (
        <div className="rounded-lg border border-line bg-surface p-4 shadow-card">
            <div className="flex items-center gap-2 text-[12.5px] text-muted">
                <span className="text-subtle [&>svg]:size-4" aria-hidden="true">
                    {icon}
                </span>
                {label}
            </div>
            <p className="mt-2 text-2xl font-semibold tracking-tight tabular-nums">{value}</p>
            {footer && <div className="mt-2">{footer}</div>}
        </div>
    );
}

function Panel({ title, children, action }: { title: string; children: React.ReactNode; action?: React.ReactNode }) {
    return (
        <section className="rounded-lg border border-line bg-surface shadow-card" aria-label={title}>
            <header className="flex items-center justify-between border-b border-line px-4 py-2.5">
                <h2 className="text-[13px] font-semibold">{title}</h2>
                {action}
            </header>
            <div className="p-2">{children}</div>
        </section>
    );
}

export function DashboardPage() {
    const { t } = useTranslation();
    const me = useCurrentUser();
    const { upload } = useUploader();
    const { itemsFor, dialogs } = useDocumentActions();
    const fileInput = useRef<HTMLInputElement>(null);
    const { data, isLoading, isError, error, refetch } = useQuery({ queryKey: ['dashboard'], queryFn: () => api.get<DashboardData>('/dashboard') });

    useEffect(() => {
        document.title = `${t('dashboard.title')} · DocSpace`;
    }, [t]);

    const limitText = (used: number, limit: number | null, fmt: (n: number) => string) =>
        limit === null ? `${fmt(used)} · ${t('dashboard.unlimited')}` : `${fmt(used)} / ${fmt(limit)}`;

    return (
        <div className="mx-auto max-w-7xl px-4 py-6 sm:px-8">
            <div className="mb-6 flex flex-wrap items-end justify-between gap-3">
                <div>
                    <h1 className="text-xl font-semibold tracking-tight">{t('dashboard.greeting', { name: me.user.name.split(' ')[0] })}</h1>
                    <p className="mt-1 text-sm text-muted">{me.current_organization.name}</p>
                </div>
                <Button variant="primary" icon={<Upload className="size-4" />} onClick={() => fileInput.current?.click()}>
                    {t('dashboard.upload_cta')}
                </Button>
                <input
                    ref={fileInput}
                    type="file"
                    multiple
                    hidden
                    onChange={(e) => {
                        if (e.target.files?.length) upload(e.target.files, null);
                        e.target.value = '';
                    }}
                />
            </div>

            {!me.user.onboarding_completed && <OnboardingChecklist />}

            {isError ? (
                <ErrorState message={error.message} onRetry={() => void refetch()} />
            ) : isLoading || !data ? (
                <div className="grid grid-cols-2 gap-3 lg:grid-cols-6">
                    {Array.from({ length: 6 }).map((_, i) => (
                        <Skeleton key={i} className="h-28" />
                    ))}
                </div>
            ) : (
                <div className="space-y-6">
                    <div className="grid grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-6">
                        <Stat icon={<FileStack />} label={t('dashboard.total_documents')} value={formatNumber(data.stats.total_documents)} />
                        <Stat
                            icon={<HardDrive />}
                            label={t('dashboard.storage_used')}
                            value={formatBytes(data.stats.storage.used)}
                            footer={
                                <>
                                    <ProgressBar value={percent(data.stats.storage.used, data.stats.storage.limit)} label={t('dashboard.storage_used')} />
                                    <p className="mt-1 text-[11px] text-subtle">{limitText(data.stats.storage.used, data.stats.storage.limit, (n) => formatBytes(n))}</p>
                                </>
                            }
                        />
                        <Stat icon={<Share2 />} label={t('dashboard.documents_shared')} value={formatNumber(data.stats.documents_shared)} />
                        <Stat icon={<FileSignature />} label={t('dashboard.pending_signatures')} value={formatNumber(data.stats.pending_signatures)} />
                        <Stat icon={<ClipboardCheck />} label={t('dashboard.pending_approvals')} value={formatNumber(data.stats.pending_approvals)} />
                        <Stat
                            icon={<Sparkles />}
                            label={t('dashboard.ai_usage')}
                            value={formatNumber(data.stats.ai_usage.used)}
                            footer={<p className="text-[11px] text-subtle">{limitText(data.stats.ai_usage.used, data.stats.ai_usage.limit, formatNumber)} · {t('dashboard.this_month')}</p>}
                        />
                    </div>

                    <section aria-labelledby="recent-heading">
                        <div className="mb-3 flex items-center justify-between">
                            <h2 id="recent-heading" className="text-[15px] font-semibold">
                                {t('dashboard.recent_documents')}
                            </h2>
                            <Link to="/app/recent" className="text-[13px] text-accent hover:underline">
                                {t('nav.recent')} →
                            </Link>
                        </div>
                        {data.recent_documents.length ? (
                            <DocumentGrid documents={data.recent_documents} itemsFor={itemsFor} />
                        ) : (
                            <div className="rounded-lg border border-dashed border-line-strong">
                                <EmptyState icon={<FileStack className="size-6" />} title={t('dashboard.no_recent')} />
                            </div>
                        )}
                    </section>

                    <div className="grid gap-4 lg:grid-cols-3">
                        <Panel title={t('dashboard.pending_actions')}>
                            {data.pending_actions.signatures.length + data.pending_actions.approvals.length === 0 ? (
                                <p className="flex items-center gap-2 px-2 py-6 text-sm text-muted">
                                    <CheckCircle2 className="size-4 text-success" aria-hidden="true" /> {t('dashboard.nothing_pending')}
                                </p>
                            ) : (
                                <ul className="divide-y divide-line">
                                    {data.pending_actions.signatures.map((s) => (
                                        <li key={s.id} className="flex items-center gap-2 px-2 py-2 text-[13px]">
                                            <FileSignature className="size-4 text-accent" aria-hidden="true" />
                                            <span className="flex-1 truncate">{s.title}</span>
                                            <span className="text-[12px] text-muted">{t('dashboard.sign')}</span>
                                        </li>
                                    ))}
                                    {data.pending_actions.approvals.map((a) => (
                                        <li key={a.id} className="flex items-center gap-2 px-2 py-2 text-[13px]">
                                            <ClipboardCheck className="size-4 text-accent" aria-hidden="true" />
                                            <Link to={`/app/documents/${a.document_id}`} className="flex-1 truncate hover:underline">
                                                {a.title} · {a.step}
                                            </Link>
                                            <span className="text-[12px] text-muted">{t('dashboard.review')}</span>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </Panel>

                        <Panel title={t('dashboard.recent_activity')}>
                            {data.recent_activity.length === 0 ? (
                                <p className="px-2 py-6 text-sm text-muted">{t('dashboard.no_activity')}</p>
                            ) : (
                                <ul className="max-h-80 space-y-0.5 overflow-y-auto scrollbar-thin">
                                    {data.recent_activity.map((a) => (
                                        <li key={a.id} className="flex gap-2.5 rounded-md px-2 py-1.5 text-[13px]">
                                            <Avatar name={a.user?.name ?? '?'} size="sm" />
                                            <div className="min-w-0">
                                                <p className="text-ink">
                                                    <ActivityText entry={a} />
                                                    {a.document && (
                                                        <>
                                                            {' · '}
                                                            <Link to={`/app/documents/${a.document.id}`} className="font-medium hover:underline">
                                                                {a.document.title}
                                                            </Link>
                                                        </>
                                                    )}
                                                </p>
                                                <p className="text-[11.5px] text-subtle">{formatRelative(a.created_at)}</p>
                                            </div>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </Panel>

                        <Panel title={t('dashboard.recent_comments')}>
                            {data.recent_comments.length === 0 ? (
                                <p className="flex items-center gap-2 px-2 py-6 text-sm text-muted">
                                    <MessageSquare className="size-4" aria-hidden="true" /> {t('dashboard.no_comments')}
                                </p>
                            ) : (
                                <ul className="divide-y divide-line">
                                    {data.recent_comments.map((c) => (
                                        <li key={c.id} className="px-2 py-2 text-[13px]">
                                            <p className="line-clamp-2">{c.body}</p>
                                            <p className="mt-0.5 text-[11.5px] text-subtle">
                                                {c.user?.name} · {c.document?.title} · {formatRelative(c.created_at)}
                                            </p>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </Panel>
                    </div>

                    <section aria-labelledby="shared-heading">
                        <div className="mb-3 flex items-center justify-between">
                            <h2 id="shared-heading" className="text-[15px] font-semibold">
                                {t('dashboard.recently_shared')}
                            </h2>
                            <Link to="/app/shared" className="text-[13px] text-accent hover:underline">
                                {t('nav.shared')} →
                            </Link>
                        </div>
                        {data.recently_shared.length ? (
                            <DocumentGrid documents={data.recently_shared} itemsFor={itemsFor} showOwner />
                        ) : (
                            <p className="rounded-lg border border-dashed border-line-strong px-4 py-8 text-center text-sm text-muted">{t('dashboard.no_shared')}</p>
                        )}
                    </section>
                </div>
            )}
            {dialogs}
        </div>
    );
}
