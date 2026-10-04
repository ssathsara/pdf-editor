import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { Link, useNavigate, useParams, useSearchParams } from 'react-router-dom';
import { EyeOff } from 'lucide-react';
import { RedactPanel, renderPageRaster } from '@/components/editor/RedactPanel';
import { toolsApi } from '@/services/tools';
import { useCapabilities } from '@/hooks/useCapabilities';
import { useQueryClient } from '@tanstack/react-query';
import { useTranslation } from 'react-i18next';
import { AlertTriangle, ArrowLeft, Check, CloudOff, Layers, Loader2, Minus, PanelRight, Plus, Redo2, Save, Undo2, History } from 'lucide-react';
import { useDocument, useDocumentPages } from '@/hooks/useDocument';
import { usePdfDocument } from '@/hooks/usePdfDocument';
import { useAutosave } from '@/hooks/useAutosave';
import { useEditorShortcuts } from '@/hooks/useEditorShortcuts';
import { documentFileUrl } from '@/services/api';
import { editorApi, waitForJob, type PageOperation, type SavedSignature } from '@/services/editor';
import { isDirty, useEditorStore } from '@/stores/editorStore';
import { toast } from '@/stores/toastStore';
import { PdfViewer, type PdfViewerHandle } from '@/components/pdf/PdfViewer';
import { EditorPageLayer } from '@/components/editor/EditorPageLayer';
import { ToolPanel } from '@/components/editor/ToolPanel';
import { PropertiesPanel } from '@/components/editor/PropertiesPanel';
import { PagesPanel, VersionsPanel } from '@/components/editor/SidePanels';
import { CropDialog, type CropBox } from '@/components/editor/CropDialog';
import { SignatureDialog } from '@/components/signatures/SignatureDialog';
import { Button, IconButton } from '@/components/ui/Button';
import { ErrorState, PageLoader } from '@/components/ui/Feedback';
import { nextZoom } from '@/components/pdf/ViewerToolbar';
import { fitWidthScale, type PageSize } from '@/utils/pdfCoordinates';
import { cn } from '@/utils/cn';
import type { EditorObject } from '@/types/editor';

function SaveIndicator() {
    const { t } = useTranslation();
    const status = useEditorStore((s) => s.saveStatus);
    const dirty = useEditorStore((s) => isDirty(s));
    const map = {
        saving: { icon: <Loader2 className="size-3.5 animate-spin" />, text: t('editor.saving'), cls: 'text-muted' },
        saved: { icon: <Check className="size-3.5" />, text: t('editor.saved'), cls: 'text-success' },
        error: { icon: <CloudOff className="size-3.5" />, text: t('editor.save_failed'), cls: 'text-danger' },
        conflict: { icon: <AlertTriangle className="size-3.5" />, text: t('editor.conflict'), cls: 'text-danger' },
        idle: { icon: null, text: '', cls: '' },
    } as const;
    const state = status === 'saved' && dirty ? { icon: null, text: t('editor.unsaved'), cls: 'text-muted' } : map[status];
    return (
        <span role="status" aria-live="polite" className={cn('hidden items-center gap-1 text-[12px] sm:flex', state.cls)}>
            {state.icon}
            {state.text}
        </span>
    );
}

export function EditorPage() {
    const { t } = useTranslation();
    const { id } = useParams<{ id: string }>();
    const navigate = useNavigate();
    const client = useQueryClient();
    const { data: doc, isLoading, isError, error, refetch: refetchDoc } = useDocument(id);
    const versionId = doc?.current_version?.id;
    const ready = doc?.kind === 'pdf' && doc.status === 'ready';
    const { pdf, error: pdfError } = usePdfDocument(ready && doc ? documentFileUrl(doc.id, { version: versionId }) : null);
    const serverPages = useDocumentPages(id, versionId, ready);
    const readOnly = !doc?.permissions.includes('edit');

    const [stateLoaded, setStateLoaded] = useState(false);
    const [page, setPage] = useState(1);
    const [zoom, setZoom] = useState<number | 'fit'>('fit');
    const [params] = useSearchParams();
    const [leftTab, setLeftTab] = useState<'pages' | 'versions' | 'redact' | null>(params.get('panel') === 'redact' ? 'redact' : null);
    const [redacting, setRedacting] = useState(false);
    const { data: caps } = useCapabilities();
    const [showProps, setShowProps] = useState(true);
    const [signatureOpen, setSignatureOpen] = useState(false);
    const [cropping, setCropping] = useState<EditorObject | null>(null);
    const [savingVersion, setSavingVersion] = useState(false);
    const viewerRef = useRef<PdfViewerHandle>(null);
    const imageInput = useRef<HTMLInputElement>(null);
    const containerRef = useRef<HTMLDivElement>(null);
    const [containerWidth, setContainerWidth] = useState(0);

    const canUndo = useEditorStore((s) => s.past.length > 0);
    const canRedo = useEditorStore((s) => s.future.length > 0);
    const objectCount = useEditorStore((s) => s.objects.length);
    const saveStatus = useEditorStore((s) => s.saveStatus);

    const { flush } = useAutosave(stateLoaded && !readOnly);

    // Load the saved editor state for the current version.
    const loadState = useCallback(async () => {
        if (!id) return;
        const state = await editorApi.getState(id);
        useEditorStore.getState().load(id, state.base_version_id, state.revision, state.objects);
        setStateLoaded(true);
    }, [id]);

    useEffect(() => {
        if (ready && versionId) void loadState();
    }, [ready, versionId, loadState]);

    useEffect(() => {
        if (doc) document.title = `${t('editor.editing')} ${doc.title} · DocSpace`;
    }, [doc, t]);

    useEffect(() => {
        if (!containerRef.current) return;
        const observer = new ResizeObserver(([entry]) => entry && setContainerWidth(entry.contentRect.width));
        observer.observe(containerRef.current);
        return () => observer.disconnect();
    }, [pdf]);

    const pages: PageSize[] = useMemo(() => serverPages.data?.map((p) => ({ width: p.width, height: p.height })) ?? [], [serverPages.data]);
    const scale = zoom === 'fit' ? (pages.length && containerWidth ? Math.min(2, fitWidthScale(pages, containerWidth, 0)) : 1) : zoom;

    const assetUrl = useCallback((assetId: string) => `/api/v1/documents/${id}/assets/${assetId}`, [id]);

    const saveVersion = useCallback(async () => {
        if (readOnly || !id || savingVersion) return;
        await flush();
        const state = useEditorStore.getState();
        if (state.saveStatus === 'conflict' || state.saveStatus === 'error') {
            toast.error(t('editor.save_failed'));
            return;
        }
        if (state.objects.length === 0) {
            toast.info(t('editor.nothing_to_save'));
            return;
        }
        if (state.objects.some((o) => o.type === 'redaction')) {
            // Saving a version never applies redactions; don't let marks vanish silently.
            toast.error(t('redact.apply_first'));
            setLeftTab('redact');
            return;
        }
        setSavingVersion(true);
        try {
            const job = await editorApi.saveVersion(id, state.baseVersionId!);
            await waitForJob(job.id);
            toast.success(t('editor.version_saved'));
            setStateLoaded(false);
            await refetchDoc();
            void client.invalidateQueries({ queryKey: ['document', id] });
            void client.invalidateQueries({ queryKey: ['documents'] });
        } catch (e) {
            toast.error(e instanceof Error ? e.message : t('app.unknown_error'));
        } finally {
            setSavingVersion(false);
        }
    }, [client, flush, id, readOnly, refetchDoc, savingVersion, t]);

    useEditorShortcuts(() => void saveVersion());

    // Tool letter shortcuts.
    useEffect(() => {
        const onKey = (e: KeyboardEvent) => {
            if (e.ctrlKey || e.metaKey || e.altKey || (e.target as HTMLElement).closest('input, textarea, select')) return;
            const tools: Record<string, Parameters<ReturnType<typeof useEditorStore.getState>['setTool']>[0]> = { v: 'select', t: 'text', p: 'pen', e: 'eraser' };
            const tool = tools[e.key.toLowerCase()];
            if (tool && !readOnly) useEditorStore.getState().setTool(tool);
        };
        window.addEventListener('keydown', onKey);
        return () => window.removeEventListener('keydown', onKey);
    }, [readOnly]);

    const placeImage = async (file: File) => {
        if (!id) return;
        try {
            const asset = await editorApi.uploadAsset(id, file);
            const size = pages[page - 1] ?? { width: 612, height: 792 };
            const width = Math.min(220, size.width * 0.5);
            const height = (width * asset.height) / Math.max(1, asset.width);
            const store = useEditorStore.getState();
            store.add({
                id: crypto.randomUUID(),
                page,
                type: 'image',
                assetId: asset.id,
                geometry: { x: (size.width - width) / 2, y: (size.height - height) / 2, width, height, rotation: 0 },
                properties: { opacity: 1 },
                zIndex: Math.max(0, ...store.objects.map((o) => o.zIndex)) + 1,
            });
            store.setTool('select');
        } catch (e) {
            toast.error(e instanceof Error ? e.message : t('app.unknown_error'));
        }
    };

    const chooseSignature = async (signature: SavedSignature) => {
        if (!id) return;
        setSignatureOpen(false);
        try {
            const asset = await editorApi.assetFromSignature(id, signature.id);
            const store = useEditorStore.getState();
            store.setToolOption('signatureAssetId', asset.id);
            store.setTool('signature');
            toast.info(t('editor.click_to_place'));
        } catch (e) {
            toast.error(e instanceof Error ? e.message : t('app.unknown_error'));
        }
    };

    const applyCrop = async (object: EditorObject, blob: Blob, box: CropBox) => {
        const asset = await editorApi.uploadAsset(id!, blob, object.type === 'image' ? 'image' : 'signature');
        useEditorStore.getState().update(object.id, (o) => ({
            ...o,
            assetId: asset.id,
            geometry: { ...o.geometry, x: o.geometry.x + o.geometry.width * box.x, y: o.geometry.y + o.geometry.height * box.y, width: o.geometry.width * box.w, height: o.geometry.height * box.h },
        }));
    };

    /**
     * Permanent redaction: the marked boxes leave the editor state first (they
     * are not flattened like other objects), then the server rebuilds each
     * affected page from pixels. On failure the marks are put back.
     */
    const applyRedactions = async (marks: EditorObject[]) => {
        if (!id || !pdf) return;
        setRedacting(true);
        const store = useEditorStore.getState();
        const before = store.objects;
        try {
            const areas = marks.map((m) => ({ page: m.page, x: Math.max(0, m.geometry.x), y: Math.max(0, m.geometry.y), width: m.geometry.width, height: m.geometry.height }));
            let rasters: Map<number, Blob> | null = null;
            if (!caps?.pdf.server_rasterize) {
                rasters = new Map();
                for (const page of new Set(areas.map((a) => a.page))) rasters.set(page, await renderPageRaster(pdf, page, 150));
            }

            useEditorStore.setState({ objects: before.filter((o) => o.type !== 'redaction') });
            store.commit(before);
            await flush();

            const job = rasters ? await toolsApi.redactWithRasters({ document_id: id, areas }, rasters) : await toolsApi.run('redact', { document_id: id, areas, confirm: true });
            await waitForJob(job.id);
            toast.success(t('redact.done'));
            setStateLoaded(false);
            await refetchDoc();
            void client.invalidateQueries({ queryKey: ['document', id] });
        } catch (e) {
            // Restore the marks so nothing is lost.
            const current = useEditorStore.getState().objects;
            useEditorStore.setState({ objects: [...current, ...marks.filter((m) => !current.some((c) => c.id === m.id))] });
            useEditorStore.getState().commit(current);
            toast.error(e instanceof Error ? e.message : t('app.unknown_error'));
        } finally {
            setRedacting(false);
        }
    };

    const applyPageOps = async (ops: PageOperation[]) => {
        try {
            const job = await editorApi.pageOperations(id!, ops);
            await waitForJob(job.id);
            toast.success(t('editor.pages_updated'));
            setStateLoaded(false);
            await refetchDoc();
            void client.invalidateQueries({ queryKey: ['document', id] });
        } catch (e) {
            toast.error(e instanceof Error ? e.message : t('app.unknown_error'));
        }
    };

    if (isLoading) return <PageLoader />;
    if (isError || !doc) return <ErrorState message={error?.message} />;
    if (doc.kind !== 'pdf') return <ErrorState message={t('editor.pdf_only')} />;

    const back = () => void flush().then(() => navigate(`/app/documents/${doc.id}`));

    return (
        <div className="flex h-full flex-col bg-bg">
            <header className="flex h-12 shrink-0 items-center gap-1.5 border-b border-line bg-surface px-2">
                <IconButton label={t('editor.back_to_viewer')} onClick={back}>
                    <ArrowLeft className="size-4" />
                </IconButton>
                <Link to="/app/dashboard" className="hidden text-[13px] font-semibold text-accent sm:block">
                    DocSpace
                </Link>
                <span className="mx-1 hidden h-5 w-px bg-line sm:block" aria-hidden="true" />
                <h1 className="min-w-0 truncate text-[14px] font-medium" title={doc.title}>
                    {doc.title}
                </h1>
                {readOnly && <span className="rounded bg-surface-2 px-1.5 text-[11px] text-muted">{t('editor.read_only')}</span>}
                <div className="ml-2 flex items-center">
                    <IconButton label={`${t('editor.undo')} (Ctrl+Z)`} disabled={!canUndo} onClick={() => useEditorStore.getState().undo()}>
                        <Undo2 className="size-4" />
                    </IconButton>
                    <IconButton label={`${t('editor.redo')} (Ctrl+Y)`} disabled={!canRedo} onClick={() => useEditorStore.getState().redo()}>
                        <Redo2 className="size-4" />
                    </IconButton>
                </div>
                <SaveIndicator />
                <div className="ml-auto flex items-center gap-1">
                    <IconButton label={t('viewer.zoom_out')} onClick={() => setZoom(nextZoom(scale, -1))}>
                        <Minus className="size-4" />
                    </IconButton>
                    <button type="button" className="h-8 min-w-14 rounded px-1 text-[12px] tabular-nums text-muted hover:bg-surface-2" onClick={() => setZoom('fit')} title={t('viewer.fit_width')}>
                        {Math.round(scale * 100)}%
                    </button>
                    <IconButton label={t('viewer.zoom_in')} onClick={() => setZoom(nextZoom(scale, 1))}>
                        <Plus className="size-4" />
                    </IconButton>
                    <span className="mx-1 h-5 w-px bg-line" aria-hidden="true" />
                    <IconButton label={t('editor.pages')} active={leftTab === 'pages'} onClick={() => setLeftTab(leftTab === 'pages' ? null : 'pages')}>
                        <Layers className="size-4" />
                    </IconButton>
                    <IconButton label={t('viewer.versions')} active={leftTab === 'versions'} onClick={() => setLeftTab(leftTab === 'versions' ? null : 'versions')}>
                        <History className="size-4" />
                    </IconButton>
                    {!readOnly && (
                        <IconButton label={t('redact.title')} active={leftTab === 'redact'} onClick={() => setLeftTab(leftTab === 'redact' ? null : 'redact')}>
                            <EyeOff className="size-4" />
                        </IconButton>
                    )}
                    <IconButton label={t('editor.properties')} active={showProps} onClick={() => setShowProps(!showProps)} className="hidden lg:inline-flex">
                        <PanelRight className="size-4" />
                    </IconButton>
                    {!readOnly && (
                        <Button size="sm" variant="primary" icon={<Save className="size-4" />} loading={savingVersion} disabled={objectCount === 0 || saveStatus === 'conflict'} onClick={() => void saveVersion()} title={t('editor.save_version_hint')}>
                            <span className="hidden sm:inline">{t('editor.save_version')}</span>
                        </Button>
                    )}
                </div>
            </header>

            {saveStatus === 'conflict' && (
                <div role="alert" className="flex items-center gap-3 border-b border-line bg-danger-soft px-4 py-2 text-[13px] text-danger">
                    <AlertTriangle className="size-4" aria-hidden="true" />
                    <span className="flex-1">{t('editor.conflict_detail')}</span>
                    <Button size="sm" onClick={() => void loadState()}>
                        {t('editor.reload')}
                    </Button>
                </div>
            )}

            <div className="flex min-h-0 flex-1 flex-col md:flex-row">
                {!readOnly && (
                    <nav className="shrink-0 border-b border-line bg-surface md:border-b-0 md:border-r" aria-label={t('editor.tools')}>
                        <ToolPanel onPickImage={() => imageInput.current?.click()} onPickSignature={() => setSignatureOpen(true)} disabled={!stateLoaded} />
                    </nav>
                )}

                {leftTab && pdf && pages.length > 0 && (
                    <aside className="hidden w-56 shrink-0 flex-col border-r border-line bg-surface md:flex" aria-label={leftTab === 'pages' ? t('editor.pages') : t('viewer.versions')}>
                        <h2 className="border-b border-line px-3 py-2.5 text-[12px] font-semibold uppercase tracking-wide text-subtle">
                            {leftTab === 'pages' ? t('editor.pages') : leftTab === 'redact' ? t('redact.title') : t('viewer.versions')}
                        </h2>
                        <div className="min-h-0 flex-1 overflow-y-auto scrollbar-thin">
                            {leftTab === 'redact' ? (
                                <RedactPanel pdf={pdf} onApply={applyRedactions} busy={redacting} />
                            ) : leftTab === 'pages' ? (
                                <PagesPanel
                                    key={versionId}
                                    pdf={pdf}
                                    pages={pages}
                                    current={page}
                                    onSelect={(n) => viewerRef.current?.scrollToPage(n, 'smooth')}
                                    onApply={applyPageOps}
                                    disabledReason={readOnly ? t('editor.read_only') : objectCount > 0 ? t('editor.save_before_pages') : null}
                                />
                            ) : (
                                <VersionsPanel
                                    documentId={doc.id}
                                    canEdit={!readOnly}
                                    onRestored={() => {
                                        setStateLoaded(false);
                                        void refetchDoc();
                                    }}
                                />
                            )}
                        </div>
                    </aside>
                )}

                <div ref={containerRef} className="relative min-h-0 min-w-0 flex-1">
                    {pdfError ? (
                        <ErrorState message={t('viewer.load_failed')} />
                    ) : doc.status === 'processing' ? (
                        <div role="status" className="flex h-full flex-col items-center justify-center gap-3 text-[13px] text-muted">
                            <Loader2 className="size-5 animate-spin text-accent" aria-hidden="true" />
                            {t('viewer.processing')}
                        </div>
                    ) : !pdf || pages.length === 0 || !stateLoaded ? (
                        <PageLoader />
                    ) : (
                        <PdfViewer
                            ref={viewerRef}
                            pdf={pdf}
                            pages={pages}
                            scale={scale}
                            rotation={0}
                            onPageChange={setPage}
                            pageLabel={(n) => `${t('viewer.page')} ${n}`}
                            renderOverlay={(n, size) => <EditorPageLayer page={n} size={size} scale={scale} rotation={0} readOnly={readOnly} assetUrl={assetUrl} />}
                        />
                    )}
                </div>

                {showProps && !readOnly && (
                    <aside className="hidden w-72 shrink-0 overflow-y-auto border-l border-line bg-surface scrollbar-thin lg:block" aria-label={t('editor.properties')}>
                        <PropertiesPanel onCropImage={setCropping} />
                    </aside>
                )}
            </div>

            <input
                ref={imageInput}
                type="file"
                accept="image/png,image/jpeg,image/webp"
                hidden
                onChange={(e) => {
                    const file = e.target.files?.[0];
                    if (file) void placeImage(file);
                    e.target.value = '';
                }}
            />
            <SignatureDialog open={signatureOpen} onClose={() => setSignatureOpen(false)} onChoose={(s) => void chooseSignature(s)} />
            {cropping?.assetId && <CropDialog src={assetUrl(cropping.assetId)} onClose={() => setCropping(null)} onCropped={(blob, box) => applyCrop(cropping, blob, box)} />}
        </div>
    );
}
