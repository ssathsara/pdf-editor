import { useEffect, useId, useRef, useState, type KeyboardEvent, type ReactNode } from 'react';
import { cn } from '@/utils/cn';

export interface MenuItem {
    label: string;
    icon?: ReactNode;
    onSelect: () => void;
    danger?: boolean;
    disabled?: boolean;
    hint?: string;
}

export type MenuEntry = MenuItem | 'separator';

interface MenuProps {
    trigger: (props: { onClick: () => void; 'aria-haspopup': 'menu'; 'aria-expanded': boolean; 'aria-controls': string }) => ReactNode;
    items: MenuEntry[];
    align?: 'start' | 'end';
    className?: string;
}

/** Accessible dropdown menu: arrow-key navigation, Escape, click-outside. */
export function Menu({ trigger, items, align = 'end', className }: MenuProps) {
    const [open, setOpen] = useState(false);
    const id = useId();
    const containerRef = useRef<HTMLDivElement>(null);
    const listRef = useRef<HTMLDivElement>(null);

    useEffect(() => {
        if (!open) return;
        const onDown = (e: MouseEvent) => {
            if (!containerRef.current?.contains(e.target as Node)) setOpen(false);
        };
        document.addEventListener('mousedown', onDown);
        listRef.current?.querySelector<HTMLButtonElement>('[role="menuitem"]:not([disabled])')?.focus();
        return () => document.removeEventListener('mousedown', onDown);
    }, [open]);

    const onKeyDown = (e: KeyboardEvent<HTMLDivElement>) => {
        const buttons = Array.from(listRef.current?.querySelectorAll<HTMLButtonElement>('[role="menuitem"]:not([disabled])') ?? []);
        const index = buttons.indexOf(document.activeElement as HTMLButtonElement);
        if (e.key === 'ArrowDown') {
            e.preventDefault();
            buttons[(index + 1) % buttons.length]?.focus();
        } else if (e.key === 'ArrowUp') {
            e.preventDefault();
            buttons[(index - 1 + buttons.length) % buttons.length]?.focus();
        } else if (e.key === 'Home') {
            e.preventDefault();
            buttons[0]?.focus();
        } else if (e.key === 'End') {
            e.preventDefault();
            buttons[buttons.length - 1]?.focus();
        } else if (e.key === 'Escape' || e.key === 'Tab') {
            setOpen(false);
            (containerRef.current?.querySelector('[aria-haspopup="menu"]') as HTMLElement | null)?.focus();
        }
    };

    return (
        <div ref={containerRef} className={cn('relative inline-flex', className)}>
            {trigger({ onClick: () => setOpen((o) => !o), 'aria-haspopup': 'menu', 'aria-expanded': open, 'aria-controls': id })}
            {open && (
                <div
                    ref={listRef}
                    id={id}
                    role="menu"
                    onKeyDown={onKeyDown}
                    className={cn(
                        'absolute top-full z-50 mt-1 min-w-48 rounded-lg border border-line bg-surface p-1 shadow-pop',
                        align === 'end' ? 'right-0' : 'left-0',
                    )}
                >
                    {items.map((item, i) =>
                        item === 'separator' ? (
                            <div key={`sep-${i}`} role="separator" className="my-1 h-px bg-line" />
                        ) : (
                            <button
                                key={item.label}
                                type="button"
                                role="menuitem"
                                disabled={item.disabled}
                                title={item.hint}
                                onClick={() => {
                                    setOpen(false);
                                    item.onSelect();
                                }}
                                className={cn(
                                    'flex w-full items-center gap-2.5 rounded-md px-2.5 py-1.5 text-left text-[13px] outline-none',
                                    'focus:bg-surface-2 hover:bg-surface-2 disabled:opacity-40',
                                    item.danger ? 'text-danger' : 'text-ink',
                                )}
                            >
                                {item.icon && <span className="text-muted [&>svg]:size-4">{item.icon}</span>}
                                {item.label}
                            </button>
                        ),
                    )}
                </div>
            )}
        </div>
    );
}
