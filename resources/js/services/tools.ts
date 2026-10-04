import { api, uploadWithProgress } from '@/services/api';
import type { JobResource } from '@/services/editor';

export type ToolOperation = 'merge' | 'split' | 'extract' | 'rotate' | 'crop' | 'compress' | 'watermark' | 'protect' | 'redact' | 'images_to_pdf' | 'convert';

export interface ToolJob extends JobResource {
    output: (JobResource['output'] & { export?: { filename: string; size_bytes: number; expires_at: string; url: string } | null; message?: string; size_before?: number; size_after?: number }) | null;
}

export const toolsApi = {
    run: (operation: ToolOperation, body: Record<string, unknown>) => api.post<ToolJob>(`/tools/${operation}`, body),
    /** Redaction with client-rendered page rasters (used when the server has no rasterizer). */
    async redactWithRasters(body: { document_id: string; areas: Array<{ page: number; x: number; y: number; width: number; height: number }> }, rasters: Map<number, Blob>) {
        const form = new FormData();
        form.append('document_id', body.document_id);
        form.append('confirm', '1');
        body.areas.forEach((a, i) => Object.entries(a).forEach(([k, v]) => form.append(`areas[${i}][${k}]`, String(v))));
        rasters.forEach((blob, page) => form.append(`rasters[${page}]`, blob, `page-${page}.png`));
        return (await uploadWithProgress<ToolJob>('/tools/redact', form)).data;
    },
};
