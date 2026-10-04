import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { ApiError } from '@/services/api';
import { authApi, organizationsApi, type RegisterPayload } from '@/services/auth';
import type { Me } from '@/types/api';

export const ME_KEY = ['me'] as const;

export function useMe() {
    return useQuery({
        queryKey: ME_KEY,
        queryFn: authApi.me,
        staleTime: 60_000,
        retry: (count, error) => !(error instanceof ApiError && (error.status === 401 || error.status === 403)) && count < 2,
    });
}

/** Non-null accessor for components rendered inside the authenticated shell. */
export function useCurrentUser(): Me {
    const { data } = useMe();
    if (!data) throw new Error('useCurrentUser() used outside of an authenticated route');
    return data;
}

export function useLogin() {
    const client = useQueryClient();
    return useMutation({
        mutationFn: (vars: { email: string; password: string; remember: boolean }) => authApi.login(vars.email, vars.password, vars.remember),
        onSuccess: (me) => {
            client.clear();
            client.setQueryData(ME_KEY, me);
        },
    });
}

export function useRegister() {
    const client = useQueryClient();
    return useMutation({
        mutationFn: (payload: RegisterPayload) => authApi.register(payload),
        onSuccess: (me) => {
            client.clear();
            client.setQueryData(ME_KEY, me);
        },
    });
}

export function useLogout() {
    const client = useQueryClient();
    return useMutation({
        mutationFn: authApi.logout,
        onSettled: () => {
            client.clear();
            window.location.assign('/app/login');
        },
    });
}

export function useSwitchOrganization() {
    const client = useQueryClient();
    return useMutation({
        mutationFn: (id: string) => organizationsApi.switch(id),
        onSuccess: (me) => {
            // Everything is workspace-scoped: drop cached lists and refetch.
            client.removeQueries({ predicate: (q) => q.queryKey[0] !== 'me' });
            client.setQueryData(ME_KEY, me);
        },
    });
}

export function useHasPermission(permission: string): boolean {
    const { data } = useMe();
    return !!data && (data.permissions.includes('*') || data.permissions.includes(permission));
}
