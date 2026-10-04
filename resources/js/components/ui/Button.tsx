import { forwardRef, type ButtonHTMLAttributes, type ReactNode } from 'react';
import { cn } from '@/utils/cn';
import { Spinner } from './Feedback';

type Variant = 'primary' | 'secondary' | 'ghost' | 'danger' | 'subtle';
type Size = 'sm' | 'md' | 'lg';

const variants: Record<Variant, string> = {
    primary: 'bg-accent text-accent-ink hover:bg-accent-hover shadow-card',
    secondary: 'bg-surface text-ink border border-line hover:bg-surface-2 shadow-card',
    ghost: 'text-muted hover:bg-surface-2 hover:text-ink',
    subtle: 'bg-surface-2 text-ink hover:bg-surface-3',
    danger: 'bg-danger text-white hover:opacity-90 shadow-card',
};

const sizes: Record<Size, string> = {
    sm: 'h-8 px-2.5 text-[13px] gap-1.5',
    md: 'h-9 px-3.5 text-sm gap-2',
    lg: 'h-11 px-5 text-[15px] gap-2',
};

export interface ButtonProps extends ButtonHTMLAttributes<HTMLButtonElement> {
    variant?: Variant;
    size?: Size;
    loading?: boolean;
    icon?: ReactNode;
}

export const Button = forwardRef<HTMLButtonElement, ButtonProps>(function Button(
    { variant = 'secondary', size = 'md', loading = false, icon, className, children, disabled, type = 'button', ...rest },
    ref,
) {
    return (
        <button
            ref={ref}
            type={type}
            disabled={disabled || loading}
            aria-busy={loading || undefined}
            className={cn(
                'inline-flex shrink-0 items-center justify-center rounded-md font-medium whitespace-nowrap transition-colors select-none',
                'disabled:pointer-events-none disabled:opacity-50',
                variants[variant],
                sizes[size],
                className,
            )}
            {...rest}
        >
            {loading ? <Spinner className="size-4" /> : icon}
            {children}
        </button>
    );
});

export interface IconButtonProps extends ButtonHTMLAttributes<HTMLButtonElement> {
    label: string;
    active?: boolean;
    size?: 'sm' | 'md';
}

/** Icon-only button: always has an accessible name and a native tooltip. */
export const IconButton = forwardRef<HTMLButtonElement, IconButtonProps>(function IconButton(
    { label, active = false, size = 'md', className, children, type = 'button', ...rest },
    ref,
) {
    return (
        <button
            ref={ref}
            type={type}
            aria-label={label}
            title={label}
            aria-pressed={active || undefined}
            className={cn(
                'inline-flex shrink-0 items-center justify-center rounded-md text-muted transition-colors',
                'hover:bg-surface-2 hover:text-ink disabled:pointer-events-none disabled:opacity-40',
                active && 'bg-accent-soft text-accent hover:bg-accent-soft hover:text-accent',
                size === 'sm' ? 'size-7' : 'size-9',
                className,
            )}
            {...rest}
        >
            {children}
        </button>
    );
});
