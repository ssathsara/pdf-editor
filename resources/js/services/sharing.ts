import { api } from '@/services/api';

export type ShareRole = 'viewer' | 'reviewer' | 'signer' | 'editor';
export type LinkPermission = 'view' | 'comment' | 'edit';

export interface ShareEntry {
    id: string;
    type: 'user' | 'team' | 'invite';
    user: { id: string; name: string; email: string } | null;
    team: { id: string; name: string } | null;
    email: string | null;
    role: ShareRole;
    can_download: boolean;
    expires_at: string | null;
}

export interface ShareLinkEntry {
    id: string;
    url: string;
    permission: LinkPermission;
    allow_download: boolean;
    has_password: boolean;
    expires_at: string | null;
    max_access_count: number | null;
    access_count: number;
    last_accessed_at: string | null;
    is_usable: boolean;
    created_at: string;
}

export interface SharingState {
    owner: { id: string; name: string; email: string } | null;
    shares: ShareEntry[];
    links: ShareLinkEntry[];
}

export interface PublicLinkInfo {
    requires_password: boolean;
    permission: LinkPermission;
    can_download: boolean;
    signed_in: boolean;
    document_id?: string | null;
    document?: { title: string; kind: string; page_count: number | null; size_bytes: number; owner: string | null; updated_at: string; pages: Array<{ width: number; height: number }> };
}

export const sharingApi = {
    get: (documentId: string) => api.get<SharingState>(`/documents/${documentId}/shares`),
    share: (documentId: string, body: { emails?: string[]; team_id?: string; role: ShareRole; can_download: boolean; expires_at?: string | null; message?: string }) =>
        api.post<ShareEntry[]>(`/documents/${documentId}/shares`, body),
    update: (documentId: string, shareId: string, body: Partial<Pick<ShareEntry, 'role' | 'can_download' | 'expires_at'>>) => api.put<ShareEntry>(`/documents/${documentId}/shares/${shareId}`, body),
    revoke: (documentId: string, shareId: string) => api.delete<null>(`/documents/${documentId}/shares/${shareId}`),
    createLink: (documentId: string, body: { permission: LinkPermission; allow_download: boolean; password?: string | null; expires_at?: string | null; max_access_count?: number | null }) =>
        api.post<ShareLinkEntry>(`/documents/${documentId}/share-links`, body),
    revokeLink: (documentId: string, linkId: string) => api.delete<null>(`/documents/${documentId}/share-links/${linkId}`),
    email: (documentId: string, body: { to: string[]; subject: string; message?: string; attach_pdf: boolean; include_link: boolean }) =>
        api.post<Array<{ id: string; to: string; status: string }>>(`/documents/${documentId}/email`, body),
    publicLink: (token: string) => api.get<PublicLinkInfo>(`/public/links/${token}`),
    unlock: (token: string, password: string) => api.post<null>(`/public/links/${token}/unlock`, { password }),
    claim: (token: string) => api.post<{ document_id: string; role: ShareRole | null }>(`/public/links/${token}/claim`),
};

export const notificationsApi = {
    list: () => api.getEnvelope<Array<{ id: string; data: Record<string, unknown> & { type: string; url?: string }; read_at: string | null; created_at: string }>>('/notifications'),
    markRead: (ids?: string[]) => api.post<null>('/notifications/read', ids ? { ids } : {}),
};
