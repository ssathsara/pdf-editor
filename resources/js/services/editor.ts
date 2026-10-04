import { api, uploadWithProgress } from '@/services/api';
import type { DocumentVersion } from '@/types/api';
import type { EditorAsset, EditorObject, EditorStateResponse } from '@/types/editor';

export interface JobResource {
    id: string;
    operation: string;
    status: 'queued' | 'running' | 'completed' | 'failed';
    progress: number;
    error: string | null;
    output: { document_ids?: string[]; version_ids?: string[] } | null;
}

export interface SavedSignature {
    id: string;
    kind: 'signature' | 'initials';
    method: 'draw' | 'type' | 'upload';
    typed_text: string | null;
    font: string | null;
    is_default: boolean;
    image_url: string;
}

export type PageOperation = { type: 'rotate'; page: number; angle: number } | { type: 'delete'; page: number } | { type: 'move'; from: number; to: number };

export const editorApi = {
    getState: (documentId: string) => api.get<EditorStateResponse>(`/documents/${documentId}/editor-state`),
    saveState: (documentId: string, body: { revision: number; base_version_id: string; objects: EditorObject[] }) =>
        api.put<{ revision: number; saved_at: string }>(`/documents/${documentId}/editor-state`, body),
    uploadAsset: async (documentId: string, file: Blob, type: 'image' | 'signature' | 'initials' = 'image') => {
        const form = new FormData();
        form.append('file', file, file instanceof File ? file.name : 'image.png');
        form.append('type', type);
        return (await uploadWithProgress<EditorAsset>(`/documents/${documentId}/assets`, form)).data;
    },
    assetFromSignature: (documentId: string, signatureId: string) => api.post<EditorAsset>(`/documents/${documentId}/assets`, { signature_id: signatureId }),
    saveVersion: (documentId: string, baseVersionId: string, changeSummary?: string) =>
        api.post<JobResource>(`/documents/${documentId}/versions`, { from: 'editor', base_version_id: baseVersionId, change_summary: changeSummary }),
    versions: (documentId: string) => api.get<DocumentVersion[]>(`/documents/${documentId}/versions`),
    restoreVersion: (documentId: string, versionId: string) => api.post<DocumentVersion>(`/documents/${documentId}/versions/${versionId}/restore`),
    pageOperations: (documentId: string, operations: PageOperation[]) => api.post<JobResource>(`/documents/${documentId}/pages/operations`, { operations }),
    job: (jobId: string) => api.get<JobResource>(`/jobs/${jobId}`),
    signatures: () => api.get<SavedSignature[]>('/me/signatures'),
    saveSignature: async (blob: Blob, meta: { kind: 'signature' | 'initials'; method: 'draw' | 'type' | 'upload'; typed_text?: string; font?: string; is_default?: boolean }) => {
        const form = new FormData();
        form.append('file', blob, 'signature.png');
        form.append('kind', meta.kind);
        form.append('method', meta.method);
        if (meta.typed_text) form.append('typed_text', meta.typed_text);
        if (meta.font) form.append('font', meta.font);
        if (meta.is_default) form.append('is_default', '1');
        return (await uploadWithProgress<SavedSignature>('/me/signatures', form)).data;
    },
    deleteSignature: (id: string) => api.delete<null>(`/me/signatures/${id}`),
};

/** Polls a queued job until it finishes (exponential-ish backoff, 10 min cap). */
export async function waitForJob(jobId: string, onProgress?: (job: JobResource) => void): Promise<JobResource> {
    const started = Date.now();
    let delay = 600;
    for (;;) {
        const job = await editorApi.job(jobId);
        onProgress?.(job);
        if (job.status === 'completed') return job;
        if (job.status === 'failed') throw new Error(job.error ?? 'The operation failed.');
        if (Date.now() - started > 10 * 60_000) throw new Error('The operation is taking too long. Check back later.');
        await new Promise((r) => setTimeout(r, delay));
        delay = Math.min(delay * 1.5, 4000);
    }
}
