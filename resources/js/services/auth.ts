import { api, ensureCsrfCookie } from '@/services/api';
import type { Capabilities, Me, Organization, User } from '@/types/api';

export interface RegisterPayload {
    name: string;
    email: string;
    password: string;
    password_confirmation: string;
    account_type: 'personal' | 'business';
    organization_name?: string;
    locale?: string;
}

export const authApi = {
    me: () => api.get<Me>('/me'),
    async login(email: string, password: string, remember: boolean): Promise<Me> {
        await ensureCsrfCookie(true);
        return api.post<Me>('/auth/login', { email, password, remember });
    },
    async register(payload: RegisterPayload): Promise<Me> {
        await ensureCsrfCookie(true);
        return api.post<Me>('/auth/register', payload);
    },
    logout: () => api.post<null>('/auth/logout'),
    forgotPassword: (email: string) => api.postEnvelope<null>('/auth/forgot-password', { email }),
    resetPassword: (body: { token: string; email: string; password: string; password_confirmation: string }) =>
        api.postEnvelope<null>('/auth/reset-password', body),
    resendVerification: () => api.postEnvelope<null>('/auth/email/verification-notification'),
    updateProfile: (body: Partial<Pick<User, 'name' | 'email' | 'timezone'>>) => api.put<User>('/me/profile', body),
    updatePreferences: (body: { locale?: string; theme?: string }) => api.put<User>('/me/preferences', body),
    updatePassword: (body: { current_password: string; password: string; password_confirmation: string }) =>
        api.put<null>('/me/password', body),
    onboarding: (body: { step?: string; complete?: boolean; skip?: boolean }) => api.post<User>('/me/onboarding', body),
    sessions: () =>
        api.get<Array<{ id: string; ip_address: string; user_agent: string; last_active_at: string; is_current: boolean }>>('/me/sessions'),
    revokeSession: (id: string) => api.delete<null>(`/me/sessions/${id}`),
    loginHistory: () => api.get<Array<{ id: string; event: string; ip_address: string; user_agent: string; created_at: string }>>('/me/login-history'),
    capabilities: () => api.get<Capabilities>('/capabilities'),
};

export const organizationsApi = {
    list: () => api.get<Organization[]>('/organizations'),
    create: (body: { name: string; type?: 'personal' | 'business' }) => api.post<Organization>('/organizations', body),
    update: (id: string, body: Partial<Organization>) => api.put<Organization>(`/organizations/${id}`, body),
    switch: (id: string) => api.post<Me>(`/organizations/${id}/switch`),
};
