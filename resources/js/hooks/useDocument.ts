import { useQuery } from '@tanstack/react-query';
import { documentsApi } from '@/services/documents';

export function useDocument(id: string | undefined) {
    return useQuery({
        queryKey: ['document', id],
        queryFn: () => documentsApi.get(id!),
        enabled: !!id,
        refetchInterval: (q) => (q.state.data?.status === 'processing' ? 2500 : false),
    });
}

export function useDocumentPages(id: string | undefined, versionId?: string, enabled = true) {
    return useQuery({
        queryKey: ['document', id, 'pages', versionId],
        queryFn: () => documentsApi.pages(id!, versionId),
        enabled: !!id && enabled,
        staleTime: 5 * 60_000,
    });
}

export function useDocumentActivity(id: string | undefined, enabled = true) {
    return useQuery({
        queryKey: ['document', id, 'activity'],
        queryFn: () => documentsApi.activity(id!),
        enabled: !!id && enabled,
    });
}
