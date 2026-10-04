import { isRouteErrorResponse, Link, useRouteError } from 'react-router-dom';
import { useTranslation } from 'react-i18next';
import { AlertTriangle } from 'lucide-react';

/** Friendly fallback for render errors, so users never see a raw stack trace. */
export function RouteError() {
    const { t } = useTranslation();
    const error = useRouteError();
    const notFound = isRouteErrorResponse(error) && error.status === 404;

    if (import.meta.env.DEV) console.error(error);

    return (
        <div role="alert" className="flex min-h-full flex-col items-center justify-center px-6 py-16 text-center">
            <AlertTriangle className="mb-3 size-7 text-danger" aria-hidden="true" />
            <h1 className="text-lg font-semibold">{notFound ? t('errors.not_found') : t('errors.crash_title')}</h1>
            <p className="mt-2 max-w-sm text-sm text-muted">{notFound ? t('errors.not_found_hint') : t('errors.crash_hint')}</p>
            <div className="mt-6 flex gap-3">
                <button type="button" onClick={() => window.location.reload()} className="text-sm font-medium text-accent hover:underline">
                    {t('app.retry')}
                </button>
                <Link to="/app/dashboard" className="text-sm font-medium text-accent hover:underline">
                    {t('errors.go_home')}
                </Link>
            </div>
        </div>
    );
}
