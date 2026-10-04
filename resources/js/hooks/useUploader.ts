import { useCallback } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import { useTranslation } from 'react-i18next';
import { uploadDocument } from '@/services/documents';
import { ApiError } from '@/services/api';
import { useUploadStore, type UploadEntry } from '@/stores/uploadStore';
import { toast } from '@/stores/toastStore';
import { useCapabilities } from './useCapabilities';

const CONCURRENCY = 3;

/**
 * Queues files for upload (3 at a time), tracks progress in the upload
 * store and refreshes document lists when each upload completes.
 */
export function useUploader() {
    const client = useQueryClient();
    const { t } = useTranslation();
    const { data: capabilities } = useCapabilities();
    const store = useUploadStore;

    const run = useCallback(
        async (entry: UploadEntry, allowDuplicate = false) => {
            store.getState().update(entry.id, { status: 'uploading', progress: 0, error: undefined });
            try {
                const doc = await uploadDocument(entry.file, {
                    folderId: entry.folderId,
                    chunkSizeBytes: (capabilities?.uploads.chunk_size_mb ?? 5) * 1024 * 1024,
                    onProgress: (p) => store.getState().update(entry.id, { progress: p }),
                    signal: entry.controller.signal,
                    allowDuplicate,
                });
                store.getState().update(entry.id, { status: 'done', progress: 1, documentId: doc.id });
                void client.invalidateQueries({ queryKey: ['documents'] });
                void client.invalidateQueries({ queryKey: ['dashboard'] });
                void client.invalidateQueries({ queryKey: ['me'] });
            } catch (error) {
                if (error instanceof ApiError && error.status === 409) {
                    const duplicateOf = error.errors.duplicate_of as { id: string; title: string } | undefined;
                    store.getState().update(entry.id, { status: 'duplicate', duplicateOf, error: error.message });
                    return;
                }
                const message = error instanceof Error ? error.message : t('app.unknown_error');
                store.getState().update(entry.id, { status: 'error', error: message });
                toast.error(`${t('documents.upload_failed', { name: entry.file.name })} — ${message}`);
            }
        },
        [capabilities, client, store, t],
    );

    const pump = useCallback(() => {
        const state = store.getState();
        const active = state.uploads.filter((u) => u.status === 'uploading').length;
        state.uploads
            .filter((u) => u.status === 'queued')
            .slice(0, Math.max(0, CONCURRENCY - active))
            .forEach((entry) => void run(entry).finally(pump));
    }, [run, store]);

    const upload = useCallback(
        (files: FileList | File[], folderId: string | null) => {
            const entries: UploadEntry[] = Array.from(files).map((file) => ({
                id: `${Date.now()}-${Math.random().toString(36).slice(2)}`,
                file,
                folderId,
                progress: 0,
                status: 'queued',
                controller: new AbortController(),
            }));
            store.getState().add(entries);
            pump();
        },
        [pump, store],
    );

    const retryAsDuplicate = useCallback((entry: UploadEntry) => void run(entry, true), [run]);

    return { upload, retryAsDuplicate };
}
