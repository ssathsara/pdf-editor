import { useCallback, useEffect, useRef } from 'react';
import { ApiError } from '@/services/api';
import { editorApi } from '@/services/editor';
import { isDirty, useEditorStore } from '@/stores/editorStore';

const DEBOUNCE_MS = 1500;

/**
 * Debounced autosave of the editor object list: one PUT per pause in
 * editing (never per mouse move). Returns `flush()` to save immediately,
 * e.g. before creating a version or leaving the page.
 */
export function useAutosave(enabled: boolean) {
    const changeCounter = useEditorStore((s) => s.changeCounter);
    const timer = useRef<number | undefined>(undefined);
    const inflight = useRef<Promise<void> | null>(null);

    const save = useCallback(async (): Promise<void> => {
        const state = useEditorStore.getState();
        if (!state.documentId || !state.baseVersionId || !isDirty(state) || state.saveStatus === 'conflict') return;
        if (inflight.current) {
            await inflight.current;
            return save();
        }
        const counter = state.changeCounter;
        state.markSaving();
        inflight.current = editorApi
            .saveState(state.documentId, { revision: state.revision, base_version_id: state.baseVersionId, objects: state.objects })
            .then((res) => useEditorStore.getState().markSaved(res.revision, counter, res.saved_at))
            .catch((error: unknown) => useEditorStore.getState().markSaveError(error instanceof ApiError && error.status === 409))
            .finally(() => {
                inflight.current = null;
            });
        await inflight.current;
    }, []);

    useEffect(() => {
        if (!enabled || changeCounter === 0) return;
        window.clearTimeout(timer.current);
        timer.current = window.setTimeout(() => void save(), DEBOUNCE_MS);
        return () => window.clearTimeout(timer.current);
    }, [changeCounter, enabled, save]);

    // Warn before closing the tab with unsaved edits.
    useEffect(() => {
        const onBeforeUnload = (e: BeforeUnloadEvent) => {
            if (isDirty(useEditorStore.getState())) {
                void save();
                e.preventDefault();
            }
        };
        window.addEventListener('beforeunload', onBeforeUnload);
        return () => window.removeEventListener('beforeunload', onBeforeUnload);
    }, [save]);

    const flush = useCallback(async () => {
        window.clearTimeout(timer.current);
        await save();
    }, [save]);

    return { flush };
}
