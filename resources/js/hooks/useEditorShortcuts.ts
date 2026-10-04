import { useEffect } from 'react';
import { useEditorStore } from '@/stores/editorStore';

/**
 * Ctrl/⌘+Z undo · Ctrl+Y / ⌘+Shift+Z redo · Ctrl/⌘+S save version ·
 * Delete/Backspace remove · Ctrl/⌘+C/V copy/paste · Esc deselect.
 * Shortcuts are ignored while typing in inputs (text boxes keep native undo).
 */
export function useEditorShortcuts(onSave: () => void) {
    useEffect(() => {
        const onKey = (e: KeyboardEvent) => {
            const store = useEditorStore.getState();
            const target = e.target as HTMLElement;
            const typing = !!target.closest('input, textarea, select, [contenteditable="true"]');
            const mod = e.ctrlKey || e.metaKey;
            const key = e.key.toLowerCase();

            if (mod && key === 's') {
                e.preventDefault();
                onSave();
                return;
            }
            if (typing) return;

            if (mod && key === 'z' && !e.shiftKey) {
                e.preventDefault();
                store.undo();
            } else if (mod && (key === 'y' || (key === 'z' && e.shiftKey))) {
                e.preventDefault();
                store.redo();
            } else if (mod && key === 'c') {
                store.copy();
            } else if (mod && key === 'v' && store.clipboard) {
                e.preventDefault();
                store.paste(crypto.randomUUID());
            } else if ((e.key === 'Delete' || e.key === 'Backspace') && store.selectedId) {
                e.preventDefault();
                store.remove(store.selectedId);
            } else if (e.key === 'Escape') {
                store.select(null);
                store.setTool('select');
            }
        };
        window.addEventListener('keydown', onKey);
        return () => window.removeEventListener('keydown', onKey);
    }, [onSave]);
}
