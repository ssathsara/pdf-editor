import { cn } from '@/utils/cn';

const palette = ['#1f5fd6', '#0f766e', '#9333ea', '#c2410c', '#be123c', '#4d7c0f', '#0369a1', '#a16207'];

function colorFor(name: string): string {
    let hash = 0;
    for (let i = 0; i < name.length; i++) hash = (hash * 31 + name.charCodeAt(i)) >>> 0;
    return palette[hash % palette.length] ?? palette[0]!;
}

export function Avatar({ name, src, size = 'md', className }: { name: string; src?: string | null; size?: 'sm' | 'md'; className?: string }) {
    const initials = name
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((part) => part[0]?.toUpperCase())
        .join('');
    const dims = size === 'sm' ? 'size-6 text-[10px]' : 'size-8 text-xs';

    if (src) return <img src={src} alt="" className={cn('rounded-full object-cover', dims, className)} />;

    return (
        <span className={cn('inline-flex items-center justify-center rounded-full font-semibold text-white', dims, className)} style={{ background: colorFor(name) }} aria-hidden="true">
            {initials || '?'}
        </span>
    );
}
