import { useQuery } from '@tanstack/react-query';
import { authApi } from '@/services/auth';

export function useCapabilities() {
    return useQuery({ queryKey: ['capabilities'], queryFn: authApi.capabilities, staleTime: 10 * 60_000 });
}
