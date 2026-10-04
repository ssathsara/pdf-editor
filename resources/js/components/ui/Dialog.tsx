import { useEffect, useRef, useState, type ReactNode } from 'react';
import { X } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { cn } from '@/utils/cn';
import { Button, IconButton } from './Button';

interface DialogProps {
    open: boolean;
    onClose: () => void;
    title: string;
    description?: ReactNode;
    children?: ReactNode;
    footer?: ReactNode;
    size?: 'sm' | 'md' | 'lg' | 'xl';
    className?: string;
}

const sizes = { sm: 'max-w-sm', md: 'max-w-md', lg: 'max-w-2xl', xl: 'max-w-4xl' };

/**
 * Modal built on the native <dialog> element: focus trapping, Escape to
 * close, inert background and focus restoration come from the platform.
 */
export function Dialog({ open, onClose, title, description, children, footer, size = 'md', className }: DialogProps) {
    const ref = useRef<HTMLDialogElement>(null);
    const { t } = useTranslation();

    useEffect(() => {
        const dialog = ref.current;
        if (!dialog) return;
        if (open && !dialog.open) dialog.showModal();
        if (!open && dialog.open) dialog.close();
    }, [open]);

    return (
        <dialog
            ref={ref}
            onCancel={(e) => {
                e.preventDefault();
                onClose();
            }}
            onClick={(e) => {
                if (e.target === ref.current) onClose(); // backdrop click
            }}
            aria-labelledby="dialog-title"
            className={cn(
                'm-auto w-[calc(100%-2rem)] rounded-xl border border-line bg-surface p-0 text-ink shadow-pop',
                'backdrop:bg-black/40 backdrop:backdrop-blur-[1px]',
                sizes[size],
                className,
            )}
        >
            {open && (
                <div className="flex max-h-[85vh] flex-col">
                    <header className="flex items-start justify-between gap-4 border-b border-line px-5 py-4">
                        <div>
                            <h2 id="dialog-title" className="text-[15px] font-semibold">
                                {title}
                            </h2>
                            {description && <div className="mt-1 text-sm text-muted">{description}</div>}
                        </div>
                        <IconButton label={t('app.close')} size="sm" onClick={onClose}>
                            <X className="size-4" />
                        </IconButton>
                    </header>
                    {children && <div className="overflow-y-auto px-5 py-4 scrollbar-thin">{children}</div>}
                    {footer && <footer className="flex justify-end gap-2 border-t border-line bg-surface-2/50 px-5 py-3">{footer}</footer>}
                </div>
            )}
        </dialog>
    );
}

interface ConfirmOptions {
    title: string;
    message: ReactNode;
    confirmLabel?: string;
    danger?: boolean;
}

export function ConfirmDialog({
    open,
    onClose,
    onConfirm,
    title,
    message,
    confirmLabel,
    danger = false,
}: ConfirmOptions & { open: boolean; onClose: () => void; onConfirm: () => Promise<unknown> | void }) {
    const { t } = useTranslation();
    const [busy, setBusy] = useState(false);

    return (
        <Dialog
            open={open}
            onClose={() => !busy && onClose()}
            title={title}
            size="sm"
            footer={
                <>
                    <Button onClick={onClose} disabled={busy}>
                        {t('app.cancel')}
                    </Button>
                    <Button
                        variant={danger ? 'danger' : 'primary'}
                        loading={busy}
                        autoFocus
                        onClick={async () => {
                            setBusy(true);
                            try {
                                await onConfirm();
                                onClose();
                            } finally {
                                setBusy(false);
                            }
                        }}
                    >
                        {confirmLabel ?? t('app.confirm')}
                    </Button>
                </>
            }
        >
            <div className="text-sm text-muted">{message}</div>
        </Dialog>
    );
}

/** Hook-driven confirm: `const confirm = useConfirm(); confirm({...}, () => doIt())`. */
export function useConfirm() {
    const [state, setState] = useState<(ConfirmOptions & { action: () => Promise<unknown> | void }) | null>(null);

    const element = state ? (
        <ConfirmDialog open onClose={() => setState(null)} onConfirm={state.action} title={state.title} message={state.message} confirmLabel={state.confirmLabel} danger={state.danger} />
    ) : null;

    return {
        confirm: (options: ConfirmOptions, action: () => Promise<unknown> | void) => setState({ ...options, action }),
        element,
    };
}
