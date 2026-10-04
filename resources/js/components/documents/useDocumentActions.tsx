import { useState, type ReactNode } from 'react';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { useTranslation } from 'react-i18next';
import { useNavigate } from 'react-router-dom';
import { Archive, ArchiveRestore, Copy, Download, ExternalLink, FolderInput, PenLine, RotateCcw, Share2, Star, StarOff, Tag, Trash2, Type } from 'lucide-react';
import { ShareDialog } from '@/components/sharing/ShareDialog';
import { documentsApi, foldersApi } from '@/services/documents';
import { documentFileUrl } from '@/services/api';
import { toast } from '@/stores/toastStore';
import { Dialog, useConfirm } from '@/components/ui/Dialog';
import { Button } from '@/components/ui/Button';
import { Field, Input, Select } from '@/components/ui/Input';
import type { MenuEntry } from '@/components/ui/Menu';
import type { DocumentItem, Folder } from '@/types/api';

type OpenDialog = { kind: 'rename' | 'move' | 'tags' | 'share'; document: DocumentItem } | null;

/**
 * Menu items + dialogs for document actions. Items are derived from the
 * `permissions` the API returned; the server re-checks every action.
 */
export function useDocumentActions() {
    const { t } = useTranslation();
    const navigate = useNavigate();
    const client = useQueryClient();
    const { confirm, element: confirmElement } = useConfirm();
    const [dialog, setDialog] = useState<OpenDialog>(null);

    const refresh = () => {
        void client.invalidateQueries({ queryKey: ['documents'] });
        void client.invalidateQueries({ queryKey: ['document'] });
        void client.invalidateQueries({ queryKey: ['dashboard'] });
        void client.invalidateQueries({ queryKey: ['folders'] });
    };

    const run = async (promise: Promise<unknown>, success: string) => {
        try {
            await promise;
            toast.success(success);
            refresh();
        } catch (e) {
            toast.error(e instanceof Error ? e.message : t('app.unknown_error'));
        }
    };

    const itemsFor = (doc: DocumentItem): MenuEntry[] => {
        const can = (p: DocumentItem['permissions'][number]) => doc.permissions.includes(p);

        if (doc.deleted_at) {
            return [
                { label: t('documents.restore'), icon: <RotateCcw />, onSelect: () => void run(documentsApi.restore(doc.id), t('documents.restored')) },
                'separator',
                {
                    label: t('documents.delete_forever'),
                    icon: <Trash2 />,
                    danger: true,
                    onSelect: () =>
                        confirm(
                            { title: t('documents.delete_forever'), message: t('documents.delete_forever_confirm', { title: doc.title }), confirmLabel: t('documents.delete_forever'), danger: true },
                            () => run(documentsApi.purge(doc.id), t('documents.deleted')),
                        ),
                },
            ];
        }

        const entries: MenuEntry[] = [
            { label: t('documents.open'), icon: <ExternalLink />, onSelect: () => navigate(`/app/documents/${doc.id}`) },
        ];
        if (can('edit') && doc.kind === 'pdf') entries.push({ label: t('documents.edit'), icon: <PenLine />, onSelect: () => navigate(`/app/documents/${doc.id}/edit`) });
        if (can('share')) entries.push({ label: t('documents.share'), icon: <Share2 />, onSelect: () => setDialog({ kind: 'share', document: doc }) });
        if (can('download')) entries.push({ label: t('documents.download'), icon: <Download />, onSelect: () => window.location.assign(documentFileUrl(doc.id, { download: true })) });
        entries.push(
            doc.is_favorite
                ? { label: t('documents.unfavorite'), icon: <StarOff />, onSelect: () => void run(documentsApi.favorite(doc.id, false), t('documents.unfavorited')) }
                : { label: t('documents.favorite'), icon: <Star />, onSelect: () => void run(documentsApi.favorite(doc.id, true), t('documents.favorited')) },
        );
        entries.push('separator');
        if (can('edit')) {
            entries.push({ label: t('app.rename'), icon: <Type />, onSelect: () => setDialog({ kind: 'rename', document: doc }) });
            entries.push({ label: t('documents.edit_tags'), icon: <Tag />, onSelect: () => setDialog({ kind: 'tags', document: doc }) });
        }
        if (can('delete')) entries.push({ label: t('documents.move_to'), icon: <FolderInput />, onSelect: () => setDialog({ kind: 'move', document: doc }) });
        if (can('download')) entries.push({ label: t('documents.duplicate'), icon: <Copy />, onSelect: () => void run(documentsApi.duplicate(doc.id), t('documents.duplicated')) });
        if (can('delete')) {
            entries.push(
                doc.archived_at
                    ? { label: t('documents.unarchive'), icon: <ArchiveRestore />, onSelect: () => void run(documentsApi.archive(doc.id, false), t('documents.unarchived_toast')) }
                    : { label: t('documents.archive'), icon: <Archive />, onSelect: () => void run(documentsApi.archive(doc.id, true), t('documents.archived_toast')) },
            );
            entries.push('separator');
            entries.push({ label: t('documents.trash'), icon: <Trash2 />, danger: true, onSelect: () => void run(documentsApi.trash(doc.id), t('documents.trashed')) });
        }
        return entries;
    };

    const dialogs: ReactNode = (
        <>
            {confirmElement}
            {dialog?.kind === 'rename' && <RenameDialog document={dialog.document} onClose={() => setDialog(null)} onDone={refresh} />}
            {dialog?.kind === 'move' && <MoveDialog document={dialog.document} onClose={() => setDialog(null)} onDone={refresh} />}
            {dialog?.kind === 'tags' && <TagsDialog document={dialog.document} onClose={() => setDialog(null)} onDone={refresh} />}
            {dialog?.kind === 'share' && <ShareDialog doc={dialog.document} onClose={() => setDialog(null)} />}
        </>
    );

    return { itemsFor, dialogs };
}

function RenameDialog({ document, onClose, onDone }: { document: DocumentItem; onClose: () => void; onDone: () => void }) {
    const { t } = useTranslation();
    const [title, setTitle] = useState(document.title);
    const [busy, setBusy] = useState(false);

    const save = async () => {
        setBusy(true);
        try {
            await documentsApi.update(document.id, { title: title.trim() });
            toast.success(t('documents.renamed'));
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
            title={t('app.rename')}
            size="sm"
            footer={
                <>
                    <Button onClick={onClose}>{t('app.cancel')}</Button>
                    <Button variant="primary" loading={busy} disabled={!title.trim()} onClick={save}>
                        {t('app.save')}
                    </Button>
                </>
            }
        >
            <form
                onSubmit={(e) => {
                    e.preventDefault();
                    void save();
                }}
            >
                <Field label={t('documents.name')}>{(p) => <Input {...p} autoFocus value={title} onChange={(e) => setTitle(e.target.value)} maxLength={200} />}</Field>
            </form>
        </Dialog>
    );
}

function folderPath(folder: Folder, all: Folder[]): string {
    const names: string[] = [];
    let node: Folder | undefined = folder;
    let guard = 0;
    while (node && guard++ < 32) {
        names.unshift(node.name);
        node = node.parent_id ? all.find((f) => f.id === node!.parent_id) : undefined;
    }
    return names.join(' / ');
}

function MoveDialog({ document, onClose, onDone }: { document: DocumentItem; onClose: () => void; onDone: () => void }) {
    const { t } = useTranslation();
    const { data: folders = [] } = useQuery({ queryKey: ['folders', 'tree'], queryFn: foldersApi.tree });
    const [target, setTarget] = useState<string>(document.folder?.id ?? '');
    const [busy, setBusy] = useState(false);

    const options = folders.map((f) => ({ id: f.id, label: folderPath(f, folders) })).sort((a, b) => a.label.localeCompare(b.label));

    const save = async () => {
        setBusy(true);
        try {
            await documentsApi.update(document.id, { folder_id: target || null });
            toast.success(t('documents.moved'));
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
            title={t('documents.move_to')}
            size="sm"
            footer={
                <>
                    <Button onClick={onClose}>{t('app.cancel')}</Button>
                    <Button variant="primary" loading={busy} onClick={save}>
                        {t('documents.move')}
                    </Button>
                </>
            }
        >
            <Field label={t('nav.folders')}>
                {(p) => (
                    <Select {...p} value={target} onChange={(e) => setTarget(e.target.value)}>
                        <option value="">{t('documents.root')}</option>
                        {options.map((o) => (
                            <option key={o.id} value={o.id}>
                                {o.label}
                            </option>
                        ))}
                    </Select>
                )}
            </Field>
        </Dialog>
    );
}

function TagsDialog({ document, onClose, onDone }: { document: DocumentItem; onClose: () => void; onDone: () => void }) {
    const { t } = useTranslation();
    const [value, setValue] = useState((document.tags ?? []).map((tag) => tag.name).join(', '));
    const [busy, setBusy] = useState(false);

    const save = async () => {
        setBusy(true);
        try {
            await documentsApi.setTags(
                document.id,
                value
                    .split(',')
                    .map((s) => s.trim())
                    .filter(Boolean),
            );
            toast.success(t('documents.tags_saved'));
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
            title={t('documents.edit_tags')}
            size="sm"
            footer={
                <>
                    <Button onClick={onClose}>{t('app.cancel')}</Button>
                    <Button variant="primary" loading={busy} onClick={save}>
                        {t('app.save')}
                    </Button>
                </>
            }
        >
            <Field label={t('documents.tags')} hint={t('documents.tags_hint')}>
                {(p) => <Input {...p} autoFocus value={value} onChange={(e) => setValue(e.target.value)} placeholder="legal, 2026, vendor" />}
            </Field>
        </Dialog>
    );
}
