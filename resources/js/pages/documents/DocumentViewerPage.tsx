import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { Link, useNavigate, useParams, useSearchParams } from 'react-router-dom';
import { useTranslation } from 'react-i18next';
import { ArrowLeft, ChevronDown, ChevronUp, Download, FileWarning, Info, MoreHorizontal, PenLine, Printer, Share2, X } from 'lucide-react';
import { ShareDialog } from '@/components/sharing/ShareDialog';
import { MessageSquare } from 'lucide-react';
import { useQuery } from '@tanstack/react-query';
import { CommentPins, CommentsPanel, type PendingPin } from '@/components/comments/CommentsPanel';
import { commentsApi } from '@/services/collaboration';
import { toPdf, toScreen } from '@/utils/pdfCoordinates';
import { useDocument, useDocumentActivity, useDocumentPages } from '@/hooks/useDocument';
import { usePdfDocument } from '@/hooks/usePdfDocument';
import { usePdfSearch } from '@/hooks/usePdfSearch';
import { documentFileUrl } from '@/services/api';
import { PdfViewer, type PdfViewerHandle } from '@/components/pdf/PdfViewer';
import { ThumbnailRail } from '@/components/pdf/ThumbnailRail';
import { OutlinePanel } from '@/components/pdf/OutlinePanel';
import { ViewerToolbar, nextZoom, type ZoomMode } from '@/components/pdf/ViewerToolbar';
import { useDocumentActions } from '@/components/documents/useDocumentActions';
import { ActivityText } from '@/components/documents/ActivityText';
import { Button, IconButton } from '@/components/ui/Button';
import { Badge, EmptyState, ErrorState, PageLoader, ProgressBar } from '@/components/ui/Feedback';
import { Menu } from '@/components/ui/Menu';
import { fitPageScale, fitWidthScale, normalizeRotation, type PageSize, type ViewRotation } from '@/utils/pdfCoordinates';
import { formatBytes, formatDate, formatRelative } from '@/utils/format';
import { cn } from '@/utils/cn';
import type { DocumentItem } from '@/types/api';

function useElementSize<T extends HTMLElement>() {
    const ref = useRef<T>(null);
    const [size, setSize] = useState({ width: 0, height: 0 });
    useEffect(() => {
        if (!ref.current) return;
        const observer = new ResizeObserver(([entry]) => {
            if (entry) setSize({ width: entry.contentRect.width, height: entry.contentRect.height });
        });
        observer.observe(ref.current);
        return () => observer.disconnect();
    }, []);
    return [ref, size] as const;
}

function printPdf(url: string): void {
    const frame = document.createElement('iframe');
    frame.style.cssText = 'position:fixed;right:0;bottom:0;width:0;height:0;border:0';
    frame.src = url;
    frame.onload = () => {
        try {
            frame.contentWindow?.focus();
            frame.contentWindow?.print();
        } finally {
            window.setTimeout(() => frame.remove(), 60_000);
        }
    };
    document.body.appendChild(frame);
}

function DetailsPanel({ doc, onClose }: { doc: DocumentItem; onClose: () => void }) {
    const { t } = useTranslation();
    const [tab, setTab] = useState<'info' | 'activity'>('info');
    const activity = useDocumentActivity(doc.id, tab === 'activity');

    return (
        <aside className="flex h-full w-80 shrink-0 flex-col border-l border-line bg-surface" aria-label={t('viewer.details')}>
            <div className="flex items-center justify-between border-b border-line px-3">
                <div role="tablist" className="flex">
                    {(['info', 'activity'] as const).map((key) => (
                        <button
                            key={key}
                            role="tab"
                            aria-selected={tab === key}
                            onClick={() => setTab(key)}
                            className={cn('-mb-px border-b-2 px-2.5 py-2.5 text-[13px] font-medium', tab === key ? 'border-accent text-ink' : 'border-transparent text-muted hover:text-ink')}
                        >
                            {t(`viewer.${key}`)}
                        </button>
                    ))}
                </div>
                <IconButton label={t('app.close')} size="sm" onClick={onClose}>
                    <X className="size-4" />
                </IconButton>
            </div>
            <div className="flex-1 overflow-y-auto p-4 scrollbar-thin" role="tabpanel">
                {tab === 'info' ? (
                    <dl className="space-y-3 text-[13px]">
                        {[
                            [t('viewer.type'), doc.extension.toUpperCase()],
                            [t('documents.size'), formatBytes(doc.size_bytes)],
                            [t('viewer.page'), doc.page_count ?? '—'],
                            [t('documents.owner'), doc.owner?.name ?? '—'],
                            [t('viewer.version'), doc.current_version ? `v${doc.current_version.number}` : '—'],
                            [t('viewer.created'), formatDate(doc.created_at, true)],
                            [t('viewer.modified'), formatDate(doc.updated_at, true)],
                        ].map(([label, value]) => (
                            <div key={String(label)} className="flex justify-between gap-4">
                                <dt className="text-muted">{label}</dt>
                                <dd className="truncate text-right">{value}</dd>
                            </div>
                        ))}
                        {doc.tags && doc.tags.length > 0 && (
                            <div>
                                <dt className="mb-1.5 text-muted">{t('documents.tags')}</dt>
                                <dd className="flex flex-wrap gap-1">
                                    {doc.tags.map((tag) => (
                                        <Badge key={tag.id}>{tag.name}</Badge>
                                    ))}
                                </dd>
                            </div>
                        )}
                    </dl>
                ) : (
                    <ul className="space-y-3">
                        {activity.data?.items.map((entry) => (
                            <li key={entry.id} className="text-[13px]">
                                <p>
                                    <ActivityText entry={entry} />
                                </p>
                                <p className="text-[11.5px] text-subtle">{formatRelative(entry.created_at)}</p>
                            </li>
                        ))}
                    </ul>
                )}
            </div>
        </aside>
    );
}

export function DocumentViewerPage() {
    const { t } = useTranslation();
    const { id } = useParams<{ id: string }>();
    const [params] = useSearchParams();
    const navigate = useNavigate();
    const { data: doc, isLoading, isError, error } = useDocument(id);
    const isPdf = doc?.kind === 'pdf' && doc.status === 'ready';
    const fileUrl = doc && doc.status === 'ready' ? documentFileUrl(doc.id, { version: doc.current_version?.id }) : null;
    const { pdf, loading, error: pdfError, progress } = usePdfDocument(isPdf ? fileUrl : null);
    const serverPages = useDocumentPages(id, doc?.current_version?.id, isPdf);
    const { itemsFor, dialogs } = useDocumentActions();

    const [viewerRef, viewerSize] = useElementSize<HTMLDivElement>();
    const shellRef = useRef<HTMLDivElement>(null);
    const pdfViewer = useRef<PdfViewerHandle>(null);
    const [zoom, setZoom] = useState<ZoomMode>('fit-width');
    const [rotation, setRotation] = useState<ViewRotation>(0);
    const [page, setPage] = useState(1);
    const [sidebar, setSidebar] = useState<'pages' | 'outline' | null>(() => (window.innerWidth >= 1024 ? 'pages' : null));
    const [details, setDetails] = useState(false);
    const [findOpen, setFindOpen] = useState(!!params.get('find'));
    const [query, setQuery] = useState(params.get('find') ?? '');
    const [matchIndex, setMatchIndex] = useState(0);
    const [fullscreen, setFullscreen] = useState(false);
    const [sharing, setSharing] = useState(false);
    const [commentsOpen, setCommentsOpen] = useState(params.get('panel') === 'comments');
    const [pinning, setPinning] = useState(false);
    const [pendingPin, setPendingPin] = useState<PendingPin | null>(null);
    const [activeComment, setActiveComment] = useState<string | null>(null);
    const commentThreads = useQuery({
        queryKey: ['comments', id, 'open'],
        queryFn: () => commentsApi.list(id!, 'open'),
        enabled: !!id && commentsOpen,
    });
    const { matches, searching, total } = usePdfSearch(pdf, findOpen ? query : '');

    // Page sizes: server-computed when available (instant), else from PDF.js.
    const [pdfSizes, setPdfSizes] = useState<PageSize[]>([]);
    useEffect(() => {
        if (!pdf || serverPages.data?.length === pdf.numPages) return;
        let cancelled = false;
        void (async () => {
            const sizes: PageSize[] = [];
            for (let n = 1; n <= pdf.numPages; n++) {
                const p = await pdf.getPage(n);
                const vp = p.getViewport({ scale: 1 });
                sizes.push({ width: vp.width, height: vp.height });
            }
            if (!cancelled) setPdfSizes(sizes);
        })();
        return () => {
            cancelled = true;
        };
    }, [pdf, serverPages.data]);

    const pages: PageSize[] = useMemo(
        () => (pdf && serverPages.data?.length === pdf.numPages ? serverPages.data.map((p) => ({ width: p.width, height: p.height })) : pdfSizes),
        [pdf, serverPages.data, pdfSizes],
    );

    const scale = useMemo(() => {
        if (typeof zoom === 'number') return zoom;
        if (!pages.length || !viewerSize.width) return 1;
        return zoom === 'fit-width'
            ? Math.min(fitWidthScale(pages, viewerSize.width, rotation), 3)
            : fitPageScale(pages[page - 1] ?? pages[0]!, viewerSize, rotation);
        // Fit-page intentionally uses the page at the time of choosing.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [zoom, pages, viewerSize.width, viewerSize.height, rotation]);

    const goTo = useCallback(
        (n: number) => {
            const clamped = Math.max(1, Math.min(n, pdf?.numPages ?? 1));
            setPage(clamped);
            pdfViewer.current?.scrollToPage(clamped);
        },
        [pdf],
    );

    // Deep link ?page=N (e.g. from search results or AI sources).
    useEffect(() => {
        const target = Number(params.get('page'));
        if (pdf && pages.length && target > 1) window.setTimeout(() => goTo(target), 50);
    }, [pdf, pages.length, params, goTo]);

    useEffect(() => {
        if (doc) document.title = `${doc.title} · DocSpace`;
    }, [doc]);

    useEffect(() => {
        const onChange = () => setFullscreen(document.fullscreenElement === shellRef.current);
        document.addEventListener('fullscreenchange', onChange);
        return () => document.removeEventListener('fullscreenchange', onChange);
    }, []);

    // Keyboard shortcuts.
    useEffect(() => {
        const onKey = (e: KeyboardEvent) => {
            const typing = (e.target as HTMLElement).closest('input, textarea, select, [contenteditable]');
            const mod = e.ctrlKey || e.metaKey;
            if (mod && e.key.toLowerCase() === 'f' && pdf) {
                e.preventDefault();
                setFindOpen(true);
                window.setTimeout(() => document.getElementById('find-input')?.focus(), 0);
            } else if (mod && (e.key === '=' || e.key === '+')) {
                e.preventDefault();
                setZoom(nextZoom(scale, 1));
            } else if (mod && e.key === '-') {
                e.preventDefault();
                setZoom(nextZoom(scale, -1));
            } else if (!typing && (e.key === 'PageDown' || (e.key === 'ArrowRight' && !mod))) {
                goTo(page + 1);
            } else if (!typing && (e.key === 'PageUp' || (e.key === 'ArrowLeft' && !mod))) {
                goTo(page - 1);
            } else if (e.key === 'Escape' && findOpen) {
                setFindOpen(false);
            }
        };
        window.addEventListener('keydown', onKey);
        return () => window.removeEventListener('keydown', onKey);
    }, [pdf, scale, page, goTo, findOpen]);

    // Jump to the current search match.
    useEffect(() => {
        let remaining = matchIndex;
        for (const m of matches) {
            if (remaining < m.count) {
                goTo(m.page);
                return;
            }
            remaining -= m.count;
        }
        // Only when the index changes, not on every incremental result.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [matchIndex]);

    useEffect(() => {
        setMatchIndex(0);
        if (matches[0]) goTo(matches[0].page);
        // Jump when the first match arrives for a new query.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [query, matches.length > 0]);

    if (isLoading) return <PageLoader />;
    if (isError || !doc) return <ErrorState message={error?.message} />;

    const canEdit = doc.permissions.includes('edit') && doc.kind === 'pdf';
    const canDownload = doc.permissions.includes('download');

    return (
        <div ref={shellRef} className="flex h-full flex-col bg-bg">
            <header className="flex h-12 shrink-0 items-center gap-2 border-b border-line bg-surface px-2 sm:px-3">
                <IconButton label={t('app.back')} onClick={() => (window.history.length > 1 ? navigate(-1) : navigate('/app/documents'))}>
                    <ArrowLeft className="size-4" />
                </IconButton>
                <div className="min-w-0 flex-1">
                    <h1 className="truncate text-[14px] font-semibold" title={doc.title}>
                        {doc.title}
                    </h1>
                    <p className="truncate text-[11.5px] text-muted">
                        {doc.owner?.name} · {formatRelative(doc.updated_at)}
                        {doc.current_version && doc.current_version.number > 1 ? ` · v${doc.current_version.number}` : ''}
                    </p>
                </div>
                {canEdit && (
                    <Link to={`/app/documents/${doc.id}/edit`}>
                        <Button size="sm" variant="primary" icon={<PenLine className="size-4" />} tabIndex={-1}>
                            <span className="hidden sm:inline">{t('viewer.open_editor')}</span>
                        </Button>
                    </Link>
                )}
                {doc.permissions.includes('share') && (
                    <Button size="sm" icon={<Share2 className="size-4" />} onClick={() => setSharing(true)}>
                        <span className="hidden sm:inline">{t('documents.share')}</span>
                    </Button>
                )}
                {fileUrl && (
                    <IconButton label={t('viewer.print')} onClick={() => printPdf(fileUrl)} className="hidden sm:inline-flex">
                        <Printer className="size-4" />
                    </IconButton>
                )}
                {canDownload && (
                    <IconButton label={t('viewer.download')} onClick={() => window.location.assign(documentFileUrl(doc.id, { download: true }))}>
                        <Download className="size-4" />
                    </IconButton>
                )}
                <IconButton
                    label={t('comments.title')}
                    active={commentsOpen}
                    onClick={() => {
                        setCommentsOpen(!commentsOpen);
                        setDetails(false);
                    }}
                >
                    <MessageSquare className="size-4" />
                </IconButton>
                <IconButton
                    label={t('viewer.details')}
                    active={details}
                    onClick={() => {
                        setDetails(!details);
                        setCommentsOpen(false);
                    }}
                >
                    <Info className="size-4" />
                </IconButton>
                <Menu
                    items={itemsFor(doc)}
                    trigger={(p) => (
                        <IconButton {...p} label={t('app.more')}>
                            <MoreHorizontal className="size-4" />
                        </IconButton>
                    )}
                />
            </header>

            {isPdf && pdf && (
                <ViewerToolbar
                    page={page}
                    pageCount={pdf.numPages}
                    onPage={goTo}
                    zoom={zoom}
                    effectiveScale={scale}
                    onZoom={setZoom}
                    onRotate={() => setRotation(normalizeRotation(rotation + 90))}
                    sidebarOpen={sidebar !== null}
                    onToggleSidebar={() => setSidebar(sidebar ? null : 'pages')}
                    findOpen={findOpen}
                    onToggleFind={() => setFindOpen(!findOpen)}
                    fullscreen={fullscreen}
                    onToggleFullscreen={() => (fullscreen ? void document.exitFullscreen() : void shellRef.current?.requestFullscreen())}
                />
            )}

            {findOpen && pdf && (
                <div className="flex items-center gap-2 border-b border-line bg-surface px-3 py-1.5" role="search">
                    <label htmlFor="find-input" className="sr-only">
                        {t('viewer.search_placeholder')}
                    </label>
                    <input
                        id="find-input"
                        autoFocus
                        value={query}
                        onChange={(e) => setQuery(e.target.value)}
                        onKeyDown={(e) => {
                            if (e.key === 'Enter' && total > 0) setMatchIndex((i) => (e.shiftKey ? (i - 1 + total) % total : (i + 1) % total));
                        }}
                        placeholder={t('viewer.search_placeholder')}
                        className="h-7 w-64 rounded border border-line bg-surface px-2 text-[13px] focus:border-accent focus:outline-none"
                    />
                    <span className="text-[12px] tabular-nums text-muted" aria-live="polite">
                        {query.trim().length < 2 ? '' : total > 0 ? t('viewer.match_count', { current: matchIndex + 1, total }) : searching ? '…' : t('viewer.no_matches')}
                    </span>
                    <IconButton size="sm" label={t('viewer.previous_page')} disabled={!total} onClick={() => setMatchIndex((i) => (i - 1 + total) % total)}>
                        <ChevronUp className="size-4" />
                    </IconButton>
                    <IconButton size="sm" label={t('viewer.next_page')} disabled={!total} onClick={() => setMatchIndex((i) => (i + 1) % total)}>
                        <ChevronDown className="size-4" />
                    </IconButton>
                    <IconButton size="sm" label={t('app.close')} className="ml-auto" onClick={() => setFindOpen(false)}>
                        <X className="size-4" />
                    </IconButton>
                </div>
            )}

            <div className="flex min-h-0 flex-1">
                {isPdf && pdf && sidebar && pages.length > 0 && (
                    <aside className="hidden w-48 shrink-0 flex-col border-r border-line bg-surface md:flex" aria-label={t('viewer.thumbnails')}>
                        <div role="tablist" className="flex border-b border-line px-2">
                            {(['pages', 'outline'] as const).map((key) => (
                                <button
                                    key={key}
                                    role="tab"
                                    aria-selected={sidebar === key}
                                    onClick={() => setSidebar(key)}
                                    className={cn('-mb-px border-b-2 px-2 py-2 text-[12.5px] font-medium', sidebar === key ? 'border-accent text-ink' : 'border-transparent text-muted')}
                                >
                                    {key === 'pages' ? t('viewer.thumbnails') : t('viewer.outline')}
                                </button>
                            ))}
                        </div>
                        <div className="min-h-0 flex-1 overflow-y-auto scrollbar-thin">
                            {sidebar === 'pages' ? (
                                <ThumbnailRail pdf={pdf} pages={pages} current={page} onSelect={goTo} label={(n) => `${t('viewer.page')} ${n}`} />
                            ) : (
                                <OutlinePanel pdf={pdf} onNavigate={goTo} />
                            )}
                        </div>
                    </aside>
                )}

                <div ref={viewerRef} className="relative min-w-0 flex-1">
                    {doc.status === 'processing' ? (
                        <EmptyState title={t('viewer.processing')} icon={<span className="size-6 animate-spin rounded-full border-2 border-accent border-t-transparent" />} />
                    ) : doc.status === 'failed' ? (
                        <ErrorState message={doc.processing_error ?? t('viewer.load_failed')} />
                    ) : doc.kind === 'image' && fileUrl ? (
                        <div className="flex h-full items-start justify-center overflow-auto bg-canvas p-6 scrollbar-thin">
                            <img src={fileUrl} alt={doc.title} className="max-w-full shadow-card" />
                        </div>
                    ) : !isPdf ? (
                        <EmptyState icon={<FileWarning className="size-6" />} title={t('viewer.not_previewable')} description={t('viewer.convert_hint')} />
                    ) : pdfError ? (
                        <ErrorState message={t('viewer.load_failed')} />
                    ) : loading || !pdf || pages.length === 0 ? (
                        <div className="mx-auto mt-24 w-64 space-y-3 text-center text-[13px] text-muted" role="status">
                            <p>{t('viewer.loading')}</p>
                            <ProgressBar value={progress * 100} label={t('viewer.loading')} />
                        </div>
                    ) : (
                        <PdfViewer
                            ref={pdfViewer}
                            pdf={pdf}
                            pages={pages}
                            scale={scale}
                            rotation={rotation}
                            highlight={findOpen ? query : undefined}
                            onPageChange={setPage}
                            pageLabel={(n) => `${t('viewer.page')} ${n}`}
                            renderOverlay={
                                commentsOpen
                                    ? (n, size) => (
                                          <>
                                              <CommentPins
                                                  threads={commentThreads.data?.data ?? []}
                                                  page={n}
                                                  position={(x, y) => toScreen({ x, y }, size, scale, rotation)}
                                                  activeId={activeComment}
                                                  onSelect={(c) => setActiveComment(c.id)}
                                              />
                                              {pinning && (
                                                  <div
                                                      role="button"
                                                      tabIndex={-1}
                                                      aria-label={t('comments.click_page')}
                                                      className="absolute inset-0 z-5 cursor-crosshair"
                                                      onClick={(e) => {
                                                          const r = e.currentTarget.getBoundingClientRect();
                                                          const p = toPdf({ x: e.clientX - r.left, y: e.clientY - r.top }, size, scale, rotation);
                                                          setPendingPin({ page: n, x: Math.round(p.x * 10) / 10, y: Math.round(p.y * 10) / 10 });
                                                          setPinning(false);
                                                      }}
                                                  />
                                              )}
                                              {pendingPin?.page === n && (
                                                  <span
                                                      className="absolute z-4 size-6 -translate-x-1/2 -translate-y-full animate-pulse rounded-full rounded-bl-none border-2 border-white bg-accent shadow-pop"
                                                      style={{ left: toScreen(pendingPin, size, scale, rotation).x, top: toScreen(pendingPin, size, scale, rotation).y }}
                                                      aria-hidden="true"
                                                  />
                                              )}
                                          </>
                                      )
                                    : undefined
                            }
                        />
                    )}
                </div>

                {commentsOpen && (
                    <aside className="flex w-full max-w-sm shrink-0 flex-col border-l border-line bg-surface max-md:fixed max-md:inset-y-0 max-md:right-0 max-md:z-40 max-md:shadow-pop" aria-label={t('comments.title')}>
                        <div className="flex items-center justify-between border-b border-line px-3 py-2">
                            <h2 className="text-[13px] font-semibold">{t('comments.title')}</h2>
                            <IconButton size="sm" label={t('app.close')} onClick={() => setCommentsOpen(false)}>
                                <X className="size-4" />
                            </IconButton>
                        </div>
                        <div className="min-h-0 flex-1">
                            <CommentsPanel
                                documentId={doc.id}
                                canComment={doc.permissions.includes('comment')}
                                activeId={activeComment}
                                onFocusThread={(c) => {
                                    setActiveComment(c.id);
                                    if (c.page_number) goTo(c.page_number);
                                }}
                                pinning={pinning}
                                onTogglePinning={() => setPinning(!pinning)}
                                pendingPin={pendingPin}
                                onClearPin={() => setPendingPin(null)}
                                currentPage={page}
                            />
                        </div>
                    </aside>
                )}

                {details && (
                    <div className="hidden lg:block">
                        <DetailsPanel doc={doc} onClose={() => setDetails(false)} />
                    </div>
                )}
            </div>
            {dialogs}
            {sharing && <ShareDialog doc={doc} onClose={() => setSharing(false)} />}
        </div>
    );
}
