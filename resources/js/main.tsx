import { StrictMode } from 'react';
import { createRoot } from 'react-dom/client';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import '@/i18n';
import { App } from './App';
import { setUnauthenticatedHandler, ApiError } from '@/services/api';
import { initTheme } from '@/stores/themeStore';

initTheme();

const queryClient = new QueryClient({
    defaultOptions: {
        queries: {
            staleTime: 15_000,
            refetchOnWindowFocus: false,
            retry: (count, error) => !(error instanceof ApiError && error.status >= 400 && error.status < 500) && count < 2,
        },
    },
});

// A 401 after we had a session means it expired: drop the cached user so the
// route guard re-fetches /me and redirects to login. (A 401 on the initial
// /me for a guest is handled by the guard itself — resetting here would loop.)
setUnauthenticatedHandler(() => {
    if (queryClient.getQueryData(['me']) !== undefined) {
        queryClient.removeQueries({ queryKey: ['me'] });
        void queryClient.invalidateQueries({ queryKey: ['me'] });
    }
});

createRoot(document.getElementById('app')!).render(
    <StrictMode>
        <QueryClientProvider client={queryClient}>
            <App />
        </QueryClientProvider>
    </StrictMode>,
);
