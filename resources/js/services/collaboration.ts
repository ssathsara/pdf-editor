import { api } from '@/services/api';

export interface Person {
    id: string;
    name: string;
    email: string;
}

export interface CommentReply {
    id: string;
    body: string;
    user: Person | null;
    created_at: string;
    can_delete: boolean;
}

export interface CommentThread {
    id: string;
    body: string;
    page_number: number | null;
    x: number | null;
    y: number | null;
    user: Person | null;
    resolved: boolean;
    resolved_at: string | null;
    resolved_by: { id: string; name: string } | null;
    created_at: string;
    edited: boolean;
    can_edit: boolean;
    can_delete: boolean;
    can_reply: boolean;
    replies: CommentReply[];
}

export interface TeamSummary {
    id: string;
    name: string;
    description: string | null;
    members_count: number;
    folders_count: number;
    my_role: 'manager' | 'member' | null;
    can_manage: boolean;
}

export interface TeamDetail {
    id: string;
    name: string;
    description: string | null;
    can_manage: boolean;
    members: Array<Person & { role: 'manager' | 'member' }>;
    folders: Array<{ id: string; name: string; team_role: string | null; documents_count: number }>;
    activity: Array<{ id: string; event: string; user: { id: string; name: string } | null; document: { id: string; title: string } | null; via_share_link: boolean; created_at: string }>;
}

export interface MembersState {
    members: Array<{ id: string; user: Person | null; role: string; joined_at: string | null; last_login_at: string | null }>;
    invitations: Array<{ id: string; email: string; role: string; expires_at: string }>;
    can_manage: boolean;
}

export const commentsApi = {
    list: (documentId: string, status: 'open' | 'resolved' | 'all' = 'open') =>
        api.getEnvelope<CommentThread[]>(`/documents/${documentId}/comments`, { status }),
    create: (documentId: string, body: { body: string; page_number?: number | null; x?: number | null; y?: number | null }) =>
        api.post<CommentThread>(`/documents/${documentId}/comments`, body),
    update: (id: string, body: string) => api.put<CommentThread>(`/comments/${id}`, { body }),
    remove: (id: string) => api.delete<null>(`/comments/${id}`),
    resolve: (id: string, resolved: boolean) => (resolved ? api.post<CommentThread>(`/comments/${id}/resolve`) : api.delete<CommentThread>(`/comments/${id}/resolve`)),
    reply: (id: string, body: string) => api.post<CommentThread>(`/comments/${id}/replies`, { body }),
    removeReply: (id: string) => api.delete<null>(`/replies/${id}`),
    people: (documentId: string, q = '') => api.get<Person[]>(`/documents/${documentId}/people`, { q }),
};

export const teamsApi = {
    list: () => api.getEnvelope<TeamSummary[]>('/teams'),
    get: (id: string) => api.get<TeamDetail>(`/teams/${id}`),
    create: (body: { name: string; description?: string }) => api.post<{ id: string; name: string }>('/teams', body),
    update: (id: string, body: { name?: string; description?: string | null }) => api.put(`/teams/${id}`, body),
    remove: (id: string) => api.delete<null>(`/teams/${id}`),
    addMember: (id: string, email: string, role: 'manager' | 'member') => api.post(`/teams/${id}/members`, { email, role }),
    updateMember: (id: string, userId: string, role: 'manager' | 'member') => api.put(`/teams/${id}/members/${userId}`, { role }),
    removeMember: (id: string, userId: string) => api.delete<null>(`/teams/${id}/members/${userId}`),
    assignFolder: (id: string, folderId: string, body: { role?: string; detach?: boolean }) => api.put(`/teams/${id}/folders/${folderId}`, body),
};

export const membersApi = {
    list: (orgId: string) => api.get<MembersState>(`/organizations/${orgId}/members`),
    invite: (orgId: string, emails: string[], role: string) => api.post(`/organizations/${orgId}/invitations`, { emails, role }),
    revokeInvitation: (orgId: string, id: string) => api.delete<null>(`/organizations/${orgId}/invitations/${id}`),
    update: (orgId: string, memberId: string, role: string) => api.put(`/organizations/${orgId}/members/${memberId}`, { role }),
    remove: (orgId: string, memberId: string) => api.delete<null>(`/organizations/${orgId}/members/${memberId}`),
    accept: (token: string) => api.postEnvelope<{ organization_id: string }>(`/invitations/${token}/accept`),
};

/** Mention tokens: @[Display Name](userId) */
export const MENTION_RE = /@\[([^\]]{1,80})\]\(([0-9A-Za-z]{26})\)/g;

export function mentionToken(person: Person): string {
    return `@[${person.name.replace(/[[\]]/g, '')}](${person.id})`;
}
