import type { ReactNode } from 'react';
import { AlertTriangle, Loader2 } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { cn } from '@/utils/cn';

export function Spinner({ className, label }: { className?: string; label?: string }) {
    return (
        <Loader2 className={cn('size-5 animate-spin text-current', className)} aria-hidden={label ? undefined : true} aria-label={label} role={label ? 'status' : undefined} />
    );
}

export function PageLoader() {
    const { t } = useTranslation();
    return (
        <div className="flex h-full min-h-60 items-center justify-center text-muted" role="status">
            <Spinner />
            <span className="sr-only">{t('app.loading')}</span>
        </div>
    );
}

export function Skeleton({ className }: { className?: string }) {
    return <div className={cn('animate-pulse rounded-md bg-surface-3', className)} aria-hidden="true" />;
}

export function EmptyState({ icon, title, description, action }: { icon?: ReactNode; title: string; description?: string; action?: ReactNode }) {
    return (
        <div className="flex flex-col items-center justify-center px-6 py-16 text-center">
            {icon && <div className="mb-4 flex size-12 items-center justify-center rounded-xl bg-surface-2 text-subtle">{icon}</div>}
            <h3 className="text-[15px] font-semibold text-ink">{title}</h3>
            {description && <p className="mt-1.5 max-w-sm text-sm text-muted">{description}</p>}
            {action && <div className="mt-5">{action}</div>}
        </div>
    );
}

export function ErrorState({ message, onRetry }: { message?: string; onRetry?: () => void }) {
    const { t } = useTranslation();
    return (
        <div role="alert" className="flex flex-col items-center justify-center px-6 py-14 text-center">
            <AlertTriangle className="mb-3 size-6 text-danger" aria-hidden="true" />
            <p className="text-sm text-ink">{message ?? t('app.unknown_error')}</p>
            {onRetry && (
                <button type="button" onClick={onRetry} className="mt-3 text-sm font-medium text-accent hover:underline">
                    {t('app.retry')}
                </button>
            )}
        </div>
    );
}

type BadgeTone = 'neutral' | 'accent' | 'success' | 'warning' | 'danger';
const badgeTones: Record<BadgeTone, string> = {
    neutral: 'bg-surface-2 text-muted',
    accent: 'bg-accent-soft text-accent',
    success: 'bg-success-soft text-success',
    warning: 'bg-warning-soft text-warning',
    danger: 'bg-danger-soft text-danger',
};

export function Badge({ tone = 'neutral', children, className }: { tone?: BadgeTone; children: ReactNode; className?: string }) {
    return (
        <span className={cn('inline-flex items-center gap-1 rounded px-1.5 py-0.5 text-[11px] font-medium leading-none', badgeTones[tone], className)}>
            {children}
        </span>
    );
}

export function ProgressBar({ value, label, tone = 'accent' }: { value: number; label?: string; tone?: 'accent' | 'danger' | 'warning' }) {
    const clamped = Math.max(0, Math.min(100, value));
    const color = tone === 'danger' ? 'bg-danger' : tone === 'warning' ? 'bg-warning' : 'bg-accent';
    return (
        <div
            className="h-1.5 w-full overflow-hidden rounded-full bg-surface-3"
            role="progressbar"
            aria-valuenow={Math.round(clamped)}
            aria-valuemin={0}
            aria-valuemax={100}
            aria-label={label}
        >
            <div className={cn('h-full rounded-full transition-[width] duration-300', color)} style={{ width: `${clamped}%` }} />
        </div>
    );
}

export function Kbd({ children }: { children: ReactNode }) {
    return <kbd className="rounded border border-line bg-surface-2 px-1 font-mono text-[10px] text-muted">{children}</kbd>;
}
