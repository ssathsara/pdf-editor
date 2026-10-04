import { useEffect, useRef, useState, type DragEvent } from 'react';
import { Link, useParams, useSearchParams } from 'react-router-dom';
import { keepPreviousData, useQuery, useQueryClient } from '@tanstack/react-query';
import { useTranslation } from 'react-i18next';
import { ChevronRight, Clock, FileStack, Folder as FolderIcon, FolderPlus, LayoutGrid, List, MoreHorizontal, Share2, Star, Trash2, Upload, Archive } from 'lucide-react';
import { documentsApi, foldersApi, type DocumentFilters, type DocumentScope } from '@/services/documents';
import { useDocumentActions } from '@/components/documents/useDocumentActions';
import { DocumentGrid, DocumentList } from '@/components/documents/DocumentCollection';
import { Button, IconButton } from '@/components/ui/Button';
import { EmptyState, ErrorState, Skeleton } from '@/components/ui/Feedback';
import { Dialog, useConfirm } from '@/components/ui/Dialog';
import { Field, Input, Select } from '@/components/ui/Input';
import { Menu } from '@/components/ui/Menu';
import { useUploader } from '@/hooks/useUploader';
import { useHasPermission } from '@/hooks/useAuth';
import { toast } from '@/stores/toastStore';
import { cn } from '@/utils/cn';
import type { Folder } from '@/types/api';

const VIEW_KEY = 'docspace.documents.view';

const SCOPE_META: Record<DocumentScope, { titleKey: string; emptyKey: string; hintKey?: string; icon: typeof FileStack }> = {
    mine: { titleKey: 'nav.my_documents', emptyKey: 'documents.empty_mine', hintKey: 'documents.empty_mine_hint', icon: FileStack },
    shared: { titleKey: 'nav.shared', emptyKey: 'documents.empty_shared', hintKey: 'documents.empty_shared_hint', icon: Share2 },
    recent: { titleKey: 'nav.recent', emptyKey: 'documents.empty_recent', hintKey: 'documents.empty_recent_hint', icon: Clock },
    favorites: { titleKey: 'nav.favorites', emptyKey: 'documents.empty_favorites', hintKey: 'documents.empty_favorites_hint', icon: Star },
    archived: { titleKey: 'nav.archived', emptyKey: 'documents.empty_archived', icon: Archive },
    trash: { titleKey: 'nav.trash', emptyKey: 'documents.empty_trash', hintKey: 'documents.empty_trash_hint', icon: Trash2 },
    all: { titleKey: 'nav.documents', emptyKey: 'documents.empty_mine', icon: FileStack },
};

function useViewMode(): ['grid' | 'list', (v: 'grid' | 'list') => void] {
    const [mode, setMode] = useState<'grid' | 'list'>(() => {
        try {
            return localStorage.getItem(VIEW_KEY) === 'list' ? 'list' : 'grid';
        } catch {
            return 'grid';
        }
    });
    return [
        mode,
        (v) => {
            setMode(v);
            try {
                localStorage.setItem(VIEW_KEY, v);
            } catch {
                /* per-viewer convenience only */
            }
        },
    ];
}

export function DocumentsPage({ scope }: { scope: DocumentScope }) {
    const { t } = useTranslation();
    const { folderId } = useParams();
    const [params, setParams] = useSearchParams();
    const [view, setView] = useViewMode();
    const { itemsFor, dialogs } = useDocumentActions();
    const { upload } = useUploader();
    const canCreate = useHasPermission('documents.create');
    const fileInput = useRef<HTMLInputElement>(null);
    const [dragging, setDragging] = useState(false);
    const [folderDialog, setFolderDialog] = useState<{ mode: 'create' } | { mode: 'rename'; folder: Folder } | null>(null);
    const { confirm, element: confirmElement } = useConfirm();
    const client = useQueryClient();

    const meta = SCOPE_META[scope];
    const showFolders = scope === 'mine';
    const page = Number(params.get('page') ?? 1);
    const filters: DocumentFilters = {
        scope,
        folder_id: showFolders ? (folderId ?? null) : undefined,
        q: params.get('q') ?? undefined,
        sort: (params.get('sort') as DocumentFilters['sort']) ?? 'updated_at',
        dir: (params.get('dir') as DocumentFilters['dir']) ?? 'desc',
        page,
        per_page: 48,
    };

    const documents = useQuery({
        queryKey: ['documents', filters],
        queryFn: ({ signal }) => documentsApi.list(filters, signal),
        placeholderData: keepPreviousData,
        // Poll while anything is still processing.
        refetchInterval: (q) => (q.state.data?.items.some((d) => d.status === 'processing') ? 3000 : false),
    });

    const folders = useQuery({
        queryKey: ['folders', folderId ?? 'root'],
        queryFn: () => foldersApi.list(folderId ?? null),
        enabled: showFolders,
    });

    const current = useQuery({
        queryKey: ['folders', 'detail', folderId],
        queryFn: () => foldersApi.get(folderId!),
        enabled: showFolders && !!folderId,
    });

    useEffect(() => {
        document.title = `${t(meta.titleKey)} · DocSpace`;
    }, [meta.titleKey, t]);

    const setParam = (key: string, value: string | null) => {
        const next = new URLSearchParams(params);
        if (value) next.set(key, value);
        else next.delete(key);
        if (key !== 'page') next.delete('page');
        setParams(next, { replace: true });
    };

    const onDrop = (e: DragEvent) => {
        e.preventDefault();
        setDragging(false);
        if (canCreate && e.dataTransfer.files.length) upload(e.dataTransfer.files, folderId ?? null);
    };

    const refreshFolders = () => void client.invalidateQueries({ queryKey: ['folders'] });

    const items = documents.data?.items ?? [];
    const folderList = showFolders && !params.get('q') ? (folders.data ?? []) : [];
    const isEmpty = !documents.isLoading && items.length === 0 && folderList.length === 0;
    const Icon = meta.icon;

    return (
        <div
            className="relative min-h-full px-4 py-6 sm:px-8"
            onDragOver={(e) => {
                if (canCreate && scope === 'mine' && e.dataTransfer.types.includes('Files')) {
                    e.preventDefault();
                    setDragging(true);
                }
            }}
            onDragLeave={(e) => {
                if (e.currentTarget === e.target) setDragging(false);
            }}
            onDrop={onDrop}
        >
            {dragging && (
                <div className="pointer-events-none absolute inset-3 z-30 flex items-center justify-center rounded-2xl border-2 border-dashed border-accent bg-accent-soft/80">
                    <p className="flex items-center gap-2 text-sm font-medium text-accent">
                        <Upload className="size-4" aria-hidden="true" /> {t('documents.drop_here')}
                    </p>
                </div>
            )}

            <header className="mb-5 flex flex-wrap items-center gap-3">
                <div className="min-w-0 flex-1">
                    <nav aria-label="Breadcrumb" className="flex items-center gap-1 text-[13px] text-muted">
                        {showFolders && folderId ? (
                            <>
                                <Link to="/app/documents" className="hover:text-ink">
                                    {t('documents.root')}
                                </Link>
                                {current.data?.breadcrumbs.map((crumb, i, all) => (
                                    <span key={crumb.id} className="flex items-center gap-1">
                                        <ChevronRight className="size-3.5" aria-hidden="true" />
                                        {i === all.length - 1 ? (
                                            <span aria-current="page" className="text-ink">
                                                {crumb.name}
                                            </span>
                                        ) : (
                                            <Link to={`/app/documents/folder/${crumb.id}`} className="hover:text-ink">
                                                {crumb.name}
                                            </Link>
                                        )}
                                    </span>
                                ))}
                            </>
                        ) : null}
                    </nav>
                    <h1 className="flex items-center gap-2 text-xl font-semibold tracking-tight">
                        {showFolders && folderId ? (current.data?.folder.name ?? '…') : t(meta.titleKey)}
                    </h1>
                </div>

                <div className="flex flex-wrap items-center gap-2">
                    <label className="sr-only" htmlFor="doc-filter">
                        {t('documents.filter_placeholder')}
                    </label>
                    <Input
                        id="doc-filter"
                        type="search"
                        placeholder={t('documents.filter_placeholder')}
                        defaultValue={params.get('q') ?? ''}
                        onChange={(e) => setParam('q', e.target.value.trim() || null)}
                        className="h-8 w-44"
                    />
                    <label className="sr-only" htmlFor="doc-sort">
                        {t('documents.sort')}
                    </label>
                    <Select
                        id="doc-sort"
                        className="h-8 w-40 text-[13px]"
                        value={`${filters.sort}:${filters.dir}`}
                        onChange={(e) => {
                            const [sort, dir] = e.target.value.split(':');
                            const next = new URLSearchParams(params);
                            next.set('sort', sort!);
                            next.set('dir', dir!);
                            setParams(next, { replace: true });
                        }}
                    >
                        <option value="updated_at:desc">{t('documents.sort_updated')}</option>
                        <option value="created_at:desc">{t('documents.sort_created')}</option>
                        <option value="title:asc">{t('documents.sort_title')}</option>
                        <option value="size:desc">{t('documents.sort_size')}</option>
                    </Select>
                    <div className="flex rounded-md border border-line bg-surface p-0.5" role="group" aria-label={t('documents.grid')}>
                        <IconButton size="sm" label={t('documents.grid')} active={view === 'grid'} onClick={() => setView('grid')}>
                            <LayoutGrid className="size-4" />
                        </IconButton>
                        <IconButton size="sm" label={t('documents.list')} active={view === 'list'} onClick={() => setView('list')}>
                            <List className="size-4" />
                        </IconButton>
                    </div>
                    {scope === 'mine' && (
                        <>
                            <Button size="sm" icon={<FolderPlus className="size-4" />} onClick={() => setFolderDialog({ mode: 'create' })}>
                                <span className="hidden sm:inline">{t('documents.new_folder')}</span>
                            </Button>
                            {canCreate && (
                                <>
                                    <Button size="sm" variant="primary" icon={<Upload className="size-4" />} onClick={() => fileInput.current?.click()}>
                                        {t('documents.upload')}
                                    </Button>
                                    <input
                                        ref={fileInput}
                                        type="file"
                                        multiple
                                        hidden
                                        accept=".pdf,.docx,.xlsx,.pptx,.jpg,.jpeg,.png,.webp,.tif,.tiff"
                                        onChange={(e) => {
                                            if (e.target.files?.length) upload(e.target.files, folderId ?? null);
                                            e.target.value = '';
                                        }}
                                    />
                                </>
                            )}
                        </>
                    )}
                </div>
            </header>

            {documents.isError ? (
                <ErrorState message={documents.error.message} onRetry={() => void documents.refetch()} />
            ) : documents.isLoading ? (
                <div className="grid grid-cols-[repeat(auto-fill,minmax(180px,1fr))] gap-3">
                    {Array.from({ length: 8 }).map((_, i) => (
                        <Skeleton key={i} className="h-52" />
                    ))}
                </div>
            ) : isEmpty ? (
                <EmptyState
                    icon={<Icon className="size-6" />}
                    title={params.get('q') ? t('documents.empty_search', { q: params.get('q') }) : t(meta.emptyKey)}
                    description={meta.hintKey ? t(meta.hintKey, { days: 30 }) : undefined}
                    action={
                        scope === 'mine' && canCreate && !params.get('q') ? (
                            <Button variant="primary" icon={<Upload className="size-4" />} onClick={() => fileInput.current?.click()}>
                                {t('documents.upload')}
                            </Button>
                        ) : undefined
                    }
                />
            ) : (
                <div className="space-y-6">
                    {folderList.length > 0 && (
                        <section aria-labelledby="folders-heading">
                            <h2 id="folders-heading" className="mb-2 text-[12px] font-medium uppercase tracking-wide text-subtle">
                                {t('documents.folders')}
                            </h2>
                            <ul className="grid grid-cols-[repeat(auto-fill,minmax(200px,1fr))] gap-2">
                                {folderList.map((folder) => (
                                    <li key={folder.id} className="group flex items-center rounded-lg border border-line bg-surface pr-1 shadow-card hover:bg-surface-2">
                                        <Link to={`/app/documents/folder/${folder.id}`} className="flex min-w-0 flex-1 items-center gap-2.5 px-3 py-2.5">
                                            <FolderIcon className="size-4 shrink-0" style={{ color: folder.color ?? 'var(--subtle)' }} aria-hidden="true" />
                                            <span className="truncate text-[13px] font-medium">{folder.name}</span>
                                            {folder.team && <span className="truncate text-[11px] text-muted">· {folder.team.name}</span>}
                                        </Link>
                                        <Menu
                                            items={[
                                                { label: t('app.rename'), onSelect: () => setFolderDialog({ mode: 'rename', folder }) },
                                                {
                                                    label: t('app.delete'),
                                                    danger: true,
                                                    onSelect: () =>
                                                        confirm({ title: t('app.delete'), message: t('documents.trash_folder_confirm', { name: folder.name }), danger: true, confirmLabel: t('app.delete') }, async () => {
                                                            await foldersApi.remove(folder.id);
                                                            refreshFolders();
                                                            void client.invalidateQueries({ queryKey: ['documents'] });
                                                        }),
                                                },
                                            ]}
                                            trigger={(props) => (
                                                <IconButton {...props} size="sm" label={`${t('app.more')}: ${folder.name}`}>
                                                    <MoreHorizontal className="size-4" />
                                                </IconButton>
                                            )}
                                        />
                                    </li>
                                ))}
                            </ul>
                        </section>
                    )}

                    {items.length > 0 && (
                        <section aria-labelledby="files-heading" className={cn(documents.isFetching && 'opacity-70 transition-opacity')}>
                            {folderList.length > 0 && (
                                <h2 id="files-heading" className="mb-2 text-[12px] font-medium uppercase tracking-wide text-subtle">
                                    {t('documents.files')}
                                </h2>
                            )}
                            {view === 'grid' ? (
                                <DocumentGrid documents={items} itemsFor={itemsFor} showOwner={scope !== 'mine'} />
                            ) : (
                                <DocumentList documents={items} itemsFor={itemsFor} showOwner={scope !== 'mine'} />
                            )}
                        </section>
                    )}

                    {documents.data && documents.data.meta.last_page > 1 && (
                        <nav className="flex items-center justify-center gap-2" aria-label="Pagination">
                            <Button size="sm" disabled={page <= 1} onClick={() => setParam('page', String(page - 1))}>
                                ←
                            </Button>
                            <span className="text-[13px] text-muted">
                                {page} / {documents.data.meta.last_page}
                            </span>
                            <Button size="sm" disabled={page >= documents.data.meta.last_page} onClick={() => setParam('page', String(page + 1))}>
                                →
                            </Button>
                        </nav>
                    )}
                </div>
            )}

            {dialogs}
            {confirmElement}
            {folderDialog && (
                <FolderDialog
                    parentId={folderId ?? null}
                    folder={folderDialog.mode === 'rename' ? folderDialog.folder : undefined}
                    onClose={() => setFolderDialog(null)}
                    onDone={refreshFolders}
                />
            )}
        </div>
    );
}

function FolderDialog({ parentId, folder, onClose, onDone }: { parentId: string | null; folder?: Folder; onClose: () => void; onDone: () => void }) {
    const { t } = useTranslation();
    const [name, setName] = useState(folder?.name ?? '');
    const [busy, setBusy] = useState(false);

    const save = async () => {
        setBusy(true);
        try {
            if (folder) await foldersApi.update(folder.id, { name: name.trim() });
            else await foldersApi.create({ name: name.trim(), parent_id: parentId });
            toast.success(t('app.saved'));
            onDone();
            onClose();
        } catch (e) {
            toast.error(e instanceof Error ? e.message : t('app.unknown_error'));
        } finally {
            setBusy(false);
        }
    };

    return (
        <Dialog
            open
            onClose={onClose}
            title={folder ? t('app.rename') : t('documents.new_folder')}
            size="sm"
            footer={
                <>
                    <Button onClick={onClose}>{t('app.cancel')}</Button>
                    <Button variant="primary" loading={busy} disabled={!name.trim()} onClick={save}>
                        {folder ? t('app.save') : t('app.create')}
                    </Button>
                </>
            }
        >
            <form
                onSubmit={(e) => {
                    e.preventDefault();
                    if (name.trim()) void save();
                }}
            >
                <Field label={t('documents.folder_name')}>{(p) => <Input {...p} autoFocus value={name} onChange={(e) => setName(e.target.value)} maxLength={120} />}</Field>
            </form>
        </Dialog>
    );
}
