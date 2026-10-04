import { Link } from 'react-router-dom';
import { useTranslation } from 'react-i18next';

export function NotFoundPage() {
    const { t } = useTranslation();
    return (
        <div className="flex min-h-[60vh] flex-col items-center justify-center px-6 text-center">
            <p className="font-mono text-sm text-subtle">404</p>
            <h1 className="mt-2 text-xl font-semibold">{t('errors.not_found')}</h1>
            <p className="mt-2 max-w-sm text-sm text-muted">{t('errors.not_found_hint')}</p>
            <Link to="/app/dashboard" className="mt-6 text-sm font-medium text-accent hover:underline">
                {t('errors.go_home')}
            </Link>
        </div>
    );
}
