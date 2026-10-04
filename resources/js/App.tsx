import { lazy, Suspense, useEffect, type ReactNode } from 'react';
import { createBrowserRouter, Navigate, Outlet, RouterProvider, useLocation } from 'react-router-dom';
import { useMe } from '@/hooks/useAuth';
import { setLocale } from '@/i18n';
import { AppShell } from '@/components/layout/AppShell';
import { RouteError } from '@/components/layout/RouteError';
import { PageLoader, ErrorState } from '@/components/ui/Feedback';
import { Toaster } from '@/components/ui/Toaster';
import { UploadPanel } from '@/components/documents/UploadPanel';
import { LoginPage } from '@/pages/auth/LoginPage';
import { RegisterPage } from '@/pages/auth/RegisterPage';
import { ForgotPasswordPage, ResetPasswordPage } from '@/pages/auth/PasswordPages';
import { DashboardPage } from '@/pages/dashboard/DashboardPage';
import { DocumentsPage } from '@/pages/documents/DocumentsPage';
import { SearchPage } from '@/pages/documents/SearchPage';
import { SettingsPage } from '@/pages/settings/SettingsPage';
import { ToolsPage } from '@/pages/tools/ToolsPage';
import { ToolPage } from '@/pages/tools/ToolPage';
import { PublicSharePage } from '@/pages/sharing/PublicSharePage';
import { TeamDetailPage, TeamsPage } from '@/pages/teams/TeamsPage';
import { AcceptInvitationPage } from '@/pages/settings/AcceptInvitationPage';
import { NotFoundPage } from '@/pages/NotFoundPage';
import { ApiError } from '@/services/api';

// Heavy routes (PDF.js, editor) are code-split.
const DocumentViewerPage = lazy(() => import('@/pages/documents/DocumentViewerPage').then((m) => ({ default: m.DocumentViewerPage })));
const EditorPage = lazy(() => import('@/pages/editor/EditorPage').then((m) => ({ default: m.EditorPage })));

function RequireAuth({ children }: { children: ReactNode }) {
    const { data, isLoading, error, refetch } = useMe();
    const location = useLocation();

    useEffect(() => {
        if (data?.user.locale) void setLocale(data.user.locale);
    }, [data?.user.locale]);

    if (isLoading) return <PageLoader />;
    if (error instanceof ApiError && (error.status === 401 || error.status === 403)) {
        return <Navigate to={`/app/login?redirect=${encodeURIComponent(location.pathname + location.search)}`} replace />;
    }
    if (error || !data) return <ErrorState message={error?.message} onRetry={() => void refetch()} />;
    return <>{children}</>;
}

function GuestOnly({ children }: { children: ReactNode }) {
    const { data, isLoading } = useMe();
    if (isLoading) return <PageLoader />;
    if (data) return <Navigate to="/app/dashboard" replace />;
    return <>{children}</>;
}

function Lazy({ children }: { children: ReactNode }) {
    return <Suspense fallback={<PageLoader />}>{children}</Suspense>;
}

const router = createBrowserRouter([
    {
        path: '/app',
        errorElement: <RouteError />,
        element: (
            <>
                <Outlet />
                <Toaster />
            </>
        ),
        children: [
            { path: 'login', element: <GuestOnly><LoginPage /></GuestOnly> },
            { path: 'register', element: <GuestOnly><RegisterPage /></GuestOnly> },
            { path: 'forgot-password', element: <ForgotPasswordPage /> },
            { path: 'reset-password', element: <ResetPasswordPage /> },
            {
                // Full-screen document routes (no sidebar).
                element: (
                    <RequireAuth>
                        <Outlet />
                        <UploadPanel />
                    </RequireAuth>
                ),
                children: [
                    { path: 'documents/:id', element: <Lazy><DocumentViewerPage /></Lazy> },
                    { path: 'documents/:id/edit', element: <Lazy><EditorPage /></Lazy> },
                ],
            },
            {
                element: (
                    <RequireAuth>
                        <AppShell />
                        <UploadPanel />
                    </RequireAuth>
                ),
                children: [
                    { index: true, element: <Navigate to="/app/dashboard" replace /> },
                    { path: 'dashboard', element: <DashboardPage /> },
                    { path: 'documents', element: <DocumentsPage scope="mine" key="mine" /> },
                    { path: 'documents/folder/:folderId', element: <DocumentsPage scope="mine" key="folder" /> },
                    { path: 'shared', element: <DocumentsPage scope="shared" key="shared" /> },
                    { path: 'recent', element: <DocumentsPage scope="recent" key="recent" /> },
                    { path: 'favorites', element: <DocumentsPage scope="favorites" key="favorites" /> },
                    { path: 'archived', element: <DocumentsPage scope="archived" key="archived" /> },
                    { path: 'trash', element: <DocumentsPage scope="trash" key="trash" /> },
                    { path: 'search', element: <SearchPage /> },
                    { path: 'tools', element: <ToolsPage /> },
                    { path: 'teams', element: <TeamsPage /> },
                    { path: 'teams/:teamId', element: <TeamDetailPage /> },
                    { path: 'invitations/:token', element: <AcceptInvitationPage /> },
                    { path: 'tools/:slug', element: <ToolPage /> },
                    { path: 'settings/*', element: <SettingsPage /> },
                    { path: '*', element: <NotFoundPage /> },
                ],
            },
        ],
    },
    {
        // Public share links (no account needed).
        path: '/s/:token',
        errorElement: <RouteError />,
        element: (
            <>
                <PublicSharePage />
                <Toaster />
            </>
        ),
    },
    { path: '*', element: <Navigate to="/app/dashboard" replace /> },
]);

export function App() {
    return <RouterProvider router={router} />;
}
