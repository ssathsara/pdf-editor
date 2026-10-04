import { api, ApiError, uploadWithProgress } from '@/services/api';
import type { ActivityEntry, DocumentItem, DocumentVersion, Folder, PageInfo, Paginated } from '@/types/api';

export type DocumentScope = 'mine' | 'shared' | 'recent' | 'favorites' | 'trash' | 'archived' | 'all';

export interface DocumentFilters {
    scope?: DocumentScope;
    folder_id?: string | null;
    q?: string;
    tag?: string;
    kind?: string;
    sort?: 'title' | 'created_at' | 'updated_at' | 'size';
    dir?: 'asc' | 'desc';
    page?: number;
    per_page?: number;
}

export interface SearchResult {
    document: DocumentItem;
    match: { pages: number[]; snippet: string | null } | null;
}

export const documentsApi = {
    list: (filters: DocumentFilters, signal?: AbortSignal): Promise<Paginated<DocumentItem>> =>
        api.paginated<DocumentItem>('/documents', { ...filters, folder_id: filters.folder_id === null ? 'root' : filters.folder_id }, signal),
    get: (id: string) => api.get<DocumentItem>(`/documents/${id}`),
    update: (id: string, body: { title?: string; folder_id?: string | null; metadata?: Record<string, unknown> }) =>
        api.put<DocumentItem>(`/documents/${id}`, body),
    trash: (id: string) => api.delete<null>(`/documents/${id}`),
    restore: (id: string) => api.post<DocumentItem>(`/documents/${id}/restore`),
    purge: (id: string) => api.delete<null>(`/documents/${id}/force`),
    duplicate: (id: string, body: { folder_id?: string | null; title?: string } = {}) => api.post<DocumentItem>(`/documents/${id}/duplicate`, body),
    favorite: (id: string, on: boolean) => (on ? api.post(`/documents/${id}/favorite`) : api.delete(`/documents/${id}/favorite`)),
    archive: (id: string, on: boolean) => (on ? api.post(`/documents/${id}/archive`) : api.delete(`/documents/${id}/archive`)),
    setTags: (id: string, tags: string[]) => api.put<Array<{ id: string; name: string; color: string | null }>>(`/documents/${id}/tags`, { tags }),
    pages: (id: string, version?: string) => api.get<PageInfo[]>(`/documents/${id}/pages`, { version }),
    activity: (id: string, page = 1) => api.paginated<ActivityEntry>(`/documents/${id}/activity`, { page }),
    versions: (id: string) => api.get<DocumentVersion[]>(`/documents/${id}/versions`),
    search: (q: string, signal?: AbortSignal) => api.get<SearchResult[]>('/search', { q }, signal),
    tags: () => api.get<Array<{ id: string; name: string; color: string | null; documents_count: number }>>('/tags'),
};

export const foldersApi = {
    list: (parentId?: string | null) => api.get<Folder[]>('/folders', { parent_id: parentId ?? undefined }),
    tree: () => api.get<Folder[]>('/folders', { tree: 1 }),
    get: (id: string) => api.get<{ folder: Folder; breadcrumbs: Array<{ id: string; name: string }> }>(`/folders/${id}`),
    create: (body: { name: string; parent_id?: string | null; color?: string | null }) => api.post<Folder>('/folders', body),
    update: (id: string, body: { name?: string; parent_id?: string | null; color?: string | null }) => api.put<Folder>(`/folders/${id}`, body),
    remove: (id: string) => api.delete<null>(`/folders/${id}`),
};

export interface UploadOptions {
    folderId?: string | null;
    chunkSizeBytes: number;
    onProgress?: (fraction: number) => void;
    signal?: AbortSignal;
    allowDuplicate?: boolean;
}

/**
 * Uploads a file directly when it fits in one chunk, otherwise through the
 * resumable chunked endpoint. Each chunk is retried up to 3 times.
 */
export async function uploadDocument(file: File, options: UploadOptions): Promise<DocumentItem> {
    if (file.size <= options.chunkSizeBytes) {
        const form = new FormData();
        form.append('file', file);
        if (options.folderId) form.append('folder_id', options.folderId);
        if (options.allowDuplicate) form.append('allow_duplicate', '1');
        const envelope = await uploadWithProgress<DocumentItem>('/documents', form, options.onProgress, options.signal);
        return envelope.data;
    }

    const session = await api.post<{ id: string; chunk_size: number; total_chunks: number }>('/uploads', {
        filename: file.name,
        total_bytes: file.size,
        folder_id: options.folderId ?? null,
    });

    for (let index = 0; index < session.total_chunks; index++) {
        const start = index * session.chunk_size;
        const blob = file.slice(start, Math.min(file.size, start + session.chunk_size));
        let attempt = 0;
        for (;;) {
            try {
                const form = new FormData();
                form.append('chunk', blob, `${index}.part`);
                await uploadWithProgress(`/uploads/${session.id}/chunks/${index}`, form, (f) =>
                    options.onProgress?.((start + f * blob.size) / file.size),
                options.signal);
                break;
            } catch (error) {
                attempt++;
                if (attempt >= 3 || options.signal?.aborted || (error instanceof ApiError && error.status >= 400 && error.status < 500)) throw error;
                await new Promise((r) => setTimeout(r, 500 * 2 ** attempt));
            }
        }
    }

    return api.post<DocumentItem>(`/uploads/${session.id}/complete`, { allow_duplicate: options.allowDuplicate ?? false });
}
