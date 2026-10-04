import { forwardRef, useId, type InputHTMLAttributes, type ReactNode, type SelectHTMLAttributes, type TextareaHTMLAttributes } from 'react';
import { cn } from '@/utils/cn';

const control =
    'w-full rounded-md border border-line bg-surface px-3 text-sm text-ink placeholder:text-subtle shadow-card transition-colors ' +
    'hover:border-line-strong focus:border-accent focus:outline-none focus:ring-2 focus:ring-accent/25 ' +
    'disabled:cursor-not-allowed disabled:opacity-60 aria-[invalid=true]:border-danger';

export const Input = forwardRef<HTMLInputElement, InputHTMLAttributes<HTMLInputElement>>(function Input({ className, ...rest }, ref) {
    return <input ref={ref} className={cn(control, 'h-9', className)} {...rest} />;
});

export const Textarea = forwardRef<HTMLTextAreaElement, TextareaHTMLAttributes<HTMLTextAreaElement>>(function Textarea({ className, ...rest }, ref) {
    return <textarea ref={ref} className={cn(control, 'min-h-20 py-2', className)} {...rest} />;
});

export const Select = forwardRef<HTMLSelectElement, SelectHTMLAttributes<HTMLSelectElement>>(function Select({ className, children, ...rest }, ref) {
    return (
        <select ref={ref} className={cn(control, 'h-9 pr-8', className)} {...rest}>
            {children}
        </select>
    );
});

interface FieldProps {
    label: string;
    error?: string;
    hint?: ReactNode;
    children: (props: { id: string; 'aria-invalid'?: boolean; 'aria-describedby'?: string }) => ReactNode;
    className?: string;
    trailing?: ReactNode;
}

/** Label + control + hint/error with correct ARIA wiring. */
export function Field({ label, error, hint, children, className, trailing }: FieldProps) {
    const id = useId();
    const describedBy = error ? `${id}-error` : hint ? `${id}-hint` : undefined;
    return (
        <div className={cn('space-y-1.5', className)}>
            <div className="flex items-baseline justify-between">
                <label htmlFor={id} className="text-[13px] font-medium text-ink">
                    {label}
                </label>
                {trailing}
            </div>
            {children({ id, 'aria-invalid': error ? true : undefined, 'aria-describedby': describedBy })}
            {error ? (
                <p id={`${id}-error`} className="text-[12.5px] text-danger">
                    {error}
                </p>
            ) : hint ? (
                <p id={`${id}-hint`} className="text-[12.5px] text-muted">
                    {hint}
                </p>
            ) : null}
        </div>
    );
}

export function Checkbox({ label, className, ...rest }: InputHTMLAttributes<HTMLInputElement> & { label: ReactNode }) {
    return (
        <label className={cn('inline-flex cursor-pointer items-center gap-2 text-sm text-ink', className)}>
            <input type="checkbox" className="size-4 rounded border-line-strong accent-accent" {...rest} />
            {label}
        </label>
    );
}
