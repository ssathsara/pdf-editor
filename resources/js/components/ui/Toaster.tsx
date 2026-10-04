import { CheckCircle2, Info, X, XCircle } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { useToastStore } from '@/stores/toastStore';
import { cn } from '@/utils/cn';

const icons = {
    info: <Info className="size-4 text-accent" aria-hidden="true" />,
    success: <CheckCircle2 className="size-4 text-success" aria-hidden="true" />,
    error: <XCircle className="size-4 text-danger" aria-hidden="true" />,
};

export function Toaster() {
    const { toasts, dismiss } = useToastStore();
    const { t } = useTranslation();

    return (
        <div aria-live="polite" aria-atomic="false" className="pointer-events-none fixed bottom-4 left-1/2 z-[100] flex w-[min(28rem,calc(100%-2rem))] -translate-x-1/2 flex-col gap-2 sm:left-auto sm:right-4 sm:translate-x-0">
            {toasts.map((toast) => (
                <div
                    key={toast.id}
                    role={toast.tone === 'error' ? 'alert' : 'status'}
                    className={cn('pointer-events-auto flex items-start gap-3 rounded-lg border border-line bg-surface px-3.5 py-3 text-sm shadow-pop')}
                >
                    <span className="mt-0.5">{icons[toast.tone]}</span>
                    <p className="flex-1 text-ink">{toast.message}</p>
                    {toast.action && (
                        <button
                            type="button"
                            className="font-medium text-accent hover:underline"
                            onClick={() => {
                                toast.action?.onClick();
                                dismiss(toast.id);
                            }}
                        >
                            {toast.action.label}
                        </button>
                    )}
                    <button type="button" aria-label={t('app.close')} className="text-subtle hover:text-ink" onClick={() => dismiss(toast.id)}>
                        <X className="size-4" />
                    </button>
                </div>
            ))}
        </div>
    );
}
