import { create } from 'zustand';

export type UploadStatus = 'queued' | 'uploading' | 'done' | 'error' | 'duplicate';

export interface UploadEntry {
    id: string;
    file: File;
    folderId: string | null;
    progress: number;
    status: UploadStatus;
    error?: string;
    documentId?: string;
    duplicateOf?: { id: string; title: string };
    controller: AbortController;
}

interface UploadState {
    uploads: UploadEntry[];
    add: (entries: UploadEntry[]) => void;
    update: (id: string, patch: Partial<UploadEntry>) => void;
    remove: (id: string) => void;
    clearFinished: () => void;
}

export const useUploadStore = create<UploadState>((set) => ({
    uploads: [],
    add: (entries) => set((s) => ({ uploads: [...s.uploads, ...entries] })),
    update: (id, patch) => set((s) => ({ uploads: s.uploads.map((u) => (u.id === id ? { ...u, ...patch } : u)) })),
    remove: (id) => set((s) => ({ uploads: s.uploads.filter((u) => u.id !== id) })),
    clearFinished: () => set((s) => ({ uploads: s.uploads.filter((u) => u.status === 'uploading' || u.status === 'queued') })),
}));
